<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\Plugin\rest\resource;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\AccessAwareRouterInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\helfi_etusivu\NewsRss\DTO\RssEnclosure;
use Drupal\helfi_etusivu\NewsRss\DTO\RssFeed;
use Drupal\helfi_etusivu\NewsRss\DTO\RssItem;
use Drupal\rest\Attribute\RestResource;
use Drupal\rest\Plugin\ResourceBase;
use Drupal\rest\ResourceResponse;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Exception\ServerResponseException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Represents published news items as an RSS resource.
 */
#[RestResource(
  id: 'helfi_etusivu_news_rss',
  label: new TranslatableMarkup('News: RSS'),
  uri_paths: [
    'canonical' => '/news/rss',
  ],
)]
final class NewsRssResource extends ResourceBase {

  public const int PAGE_SIZE = 15;

  /**
   * The maximum number of results Elasticsearch pages through.
   *
   * @see https://www.elastic.co/docs/reference/elasticsearch/index-settings/index-modules#index-max-result-window
   */
  private const int MAX_RESULT_WINDOW = 10000;

  /**
   * The Elastic client.
   *
   * @var \Elastic\Elasticsearch\Client
   */
  private Client $client;

  /**
   * The language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  private LanguageManagerInterface $languageManager;

  /**
   * The elastic index.
   *
   * @var string
   */
  private string $elasticIndex;

  /**
   * {@inheritdoc}
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): self {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->client = $container->get('helfi_platform_config.etusivu_elastic_client');
    $instance->languageManager = $container->get(LanguageManagerInterface::class);
    $instance->elasticIndex = $container->getParameter('helfi_etusivu.news_rss_elastic_index');
    return $instance;
  }

  /**
   * Parses the value from elastic response.
   *
   * @param string $key
   *   The key.
   * @param array<mixed> $result
   *   The result.
   *
   * @return string|int|bool|null
   *   The return value.
   */
  private function parseSourceValue(string $key, array $result): null|string|int|bool {
    if (!isset($result['_source'][$key])) {
      return NULL;
    }
    return array_first($result['_source'][$key]);
  }

  /**
   * Builds the elastic query for given parameters.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param string $langcode
   *   The langcode.
   *
   * @return array<mixed>
   *   The elastic query.
   */
  private function buildQuery(Request $request, string $langcode): array {
    $query = [
      'bool' => [
        'filter' => [
          ['term' => ['search_api_language' => $langcode]],
        ],
        'must' => [
          ['term' => ['entity_type' => 'node']],
        ],
      ],
    ];

    if ($keyword = $request->query->get('keyword')) {
      $query['bool']['must'][] = [
        'bool' => [
          'minimum_should_match' => 1,
          'should' => [
            [
              // Unlike 'query_string', this doesn't fail on invalid syntax or
              // allow querying other fields.
              'simple_query_string' => [
                'fields' => [
                  'fulltext_title^2',
                  'field_lead_in^1.5',
                  'text_content^.1',
                ],
                'query' => "$keyword~",
              ],
            ],
            [
              'wildcard' => ['title.keyword' => '*' . addcslashes($keyword, '\\*?') . '*'],
            ],
          ],
        ],
      ];
    }

    $filters = [
      'topic' => 'news_tags',
      'neighbourhoods' => 'neighbourhoods',
      'groups' => 'news_groups',
    ];

    $params = $request->query->all();

    foreach ($filters as $queryField => $elasticField) {
      if (!isset($params[$queryField])) {
        continue;
      }
      $queryValue = $params[$queryField];

      if (!is_array($queryValue)) {
        $queryValue = [$queryValue];
      }

      // Upper bound for query filters.
      if (count($queryValue) > 100) {
        throw new BadRequestException('Too many filters.');
      }
      // Filter fields are indexed as integer term IDs. Elasticsearch fails
      // with a 400 error if any other value is used in the terms query.
      if (array_any($queryValue, fn (mixed $value) => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === FALSE)) {
        throw new BadRequestException('Invalid filter.');
      }
      $query['bool']['must'][] = [
        'terms' => [$elasticField => $queryValue],
      ];
    }

    return $query;
  }

  /**
   * Gets the requested page.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return int
   *   The page number.
   *
   * @throws \Symfony\Component\HttpFoundation\Exception\BadRequestException
   *   If the page is not a number or it's beyond the result window.
   */
  private function getPage(Request $request): int {
    $page = filter_var($request->query->get('page', 0), FILTER_VALIDATE_INT, [
      'options' => [
        'min_range' => 0,
        'max_range' => intdiv(self::MAX_RESULT_WINDOW - self::PAGE_SIZE, self::PAGE_SIZE),
      ],
    ]);

    if ($page === FALSE) {
      throw new BadRequestException('Invalid page.');
    }
    return $page;
  }

  /**
   * Creates an RSS item object.
   *
   * @param array<mixed> $result
   *   The elastic result.
   *
   * @return \Drupal\helfi_etusivu\NewsRss\DTO\RssItem
   *   The RSS item.
   */
  private function createRssItem(array $result): RssItem {
    $enclosure = NULL;

    // Main image is not required field.
    if ($mainImage = $this->parseSourceValue('main_image_url', $result)) {
      $mainImage = json_decode((string) $mainImage);

      if (isset($mainImage->original->url, $mainImage->original->size, $mainImage->original->mime)) {
        $enclosure = new RssEnclosure(
          url: (string) $mainImage->original->url,
          length: (int) $mainImage->original->size,
          type: (string) $mainImage->original->mime,
        );
      }
    }
    $leadText = $this->parseSourceValue('field_lead_in_raw', $result) ?? '';
    return new RssItem(
      title: (string) $this->parseSourceValue('title', $result),
      link: (string) $this->parseSourceValue('url', $result),
      description: (string) $leadText,
      pubDate: DrupalDateTime::createFromTimestamp((int) $this->parseSourceValue('published_at', $result))->format('r'),
      guid: (string) $this->parseSourceValue('uuid', $result),
      enclosure: $enclosure,
    );
  }

  /**
   * Responds to GET requests.
   *
   * Returns a list of published news items in the current content language.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return \Drupal\rest\ResourceResponse
   *   The response containing RSS-serializable news item data.
   */
  public function get(Request $request): ResourceResponse {
    $langcode = $this->languageManager
      ->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)
      ->getId();

    $currentPage = $this->getPage($request);

    try {
      $results = $this->client->search([
        'index' => $this->elasticIndex,
        'body' => [
          'sort' => [
            '_score',
            ['published_at' => ['order' => 'desc']],
          ],
          'query' => $this->buildQuery($request, $langcode),
          'size' => self::PAGE_SIZE,
          'from' => $currentPage * self::PAGE_SIZE,
        ],
      ])->asArray();
    }
    catch (ClientResponseException | ServerResponseException $e) {
      throw new HttpException(500, 'Elastic search error');
    }

    $cacheableMetadata = (new CacheableMetadata())
      ->addCacheableDependency($request->attributes->get(AccessAwareRouterInterface::ACCESS_RESULT))
      ->addCacheContexts(['languages:language_content', 'url.query_args'])
      // This should invalidate caches when index is updated.
      ->addCacheTags(['search_api_list:news']);

    $items = [];
    foreach ($results['hits']['hits'] ?? [] as $result) {
      $items[] = $this->createRssItem($result);
    }

    $feed = new RssFeed(
      title: (string) new TranslatableMarkup('News'),
      link: $request->getSchemeAndHttpHost(),
      language: $langcode,
      description: (string) new TranslatableMarkup('feed'),
      items: $items,
    );
    $response = new ResourceResponse($feed, 200, [
      'X-Total-Count' => $results['hits']['total']['value'] ?? 0,
      'X-Page-Size' => self::PAGE_SIZE,
      'X-Page' => $currentPage,
    ]);
    $response->addCacheableDependency($cacheableMetadata);

    return $response;
  }

}
