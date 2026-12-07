<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\external_entities\Entity\Query\External\Query;
use Drupal\helfi_api_base\Environment\ActiveServiceTrait;
use Drupal\helfi_api_base\Environment\EnvironmentResolverInterface;
use Drupal\helfi_etusivu\HelsinkiNearYou\Enum\InternalSearchLink;
use Drupal\helfi_etusivu\HelsinkiNearYou\Enum\ServiceMapLink;
use Drupal\helfi_api_base\ServiceMap\DTO\Location;
use Drupal\helfi_api_base\ServiceMap\ServiceMapException;
use Drupal\helfi_api_base\ServiceMap\ServiceMapInterface;
use Drupal\helfi_paragraphs_news_list\Entity\ExternalEntity\Term;
use Drupal\helfi_etusivu\HelsinkiNearYou\RoadworkData\RoadworkDataServiceInterface;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\District;
use GuzzleHttp\Exception\ConnectException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Helsinki near you controller.
 */
final class ResultsController extends ControllerBase {

  use ActiveServiceTrait;
  use HtmxContainerTrait;

  public function __construct(
    private readonly ServiceMapInterface $serviceMap,
    private readonly RoadworkDataServiceInterface $roadworkDataService,
    LanguageManagerInterface $languageManager,
    protected readonly EnvironmentResolverInterface $environmentResolver,
    #[Autowire(service: 'logger.channel.helfi_etusivu')]
    private readonly LoggerInterface $logger,
  ) {
    $this->languageManager = $languageManager;
  }

  /**
   * Returns a renderable array.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return array|\Symfony\Component\HttpFoundation\RedirectResponse
   *   A renderable array or redirect response.
   */
  public function content(Request $request): array|RedirectResponse {
    $address = $request->query->get('home_address');

    if (!$address) {
      return $this->redirect('helfi_etusivu.helsinki_near_you');
    }
    try {
      $address = $this->serviceMap->search(urldecode($address))[0] ?? NULL;

      if (!$address) {
        return $this->redirect('helfi_etusivu.helsinki_near_you');
      }
    }
    catch (ServiceMapException $e) {
      // Don't log the connection errors, like timeouts. The API is expected
      // to be slow or unavailable at times.
      if (!$e->getPrevious() instanceof ConnectException) {
        Error::logException($this->logger, $e);
      }

      return $this->redirect('helfi_etusivu.helsinki_near_you');
    }

    // Store address data in request attributes for use by blocks.
    $request->attributes->set('helsinki_near_you_address', $address);

    $langcode = $this->languageManager
      ->getCurrentLanguage()
      ->getId();
    $addressName = $address->streetName->getName($langcode);

    $neighborhoods = $this->getNearbyNewsNeighbourhoods($address->location, $langcode);
    $newsQuery = [
      'neighbourhoods' => array_values(array_map(static fn (Term $term) => $term->getTid(), $neighborhoods)),
    ];

    $build = [
      '#theme' => 'helsinki_near_you_results_page',
    ];

    $this->applyStatistics($request, $address->location, $build);

    return $build + [
      '#attached' => [
        'drupalSettings' => [
          'helfi_news_archive' => [
            'elastic_proxy_url' => $this->getPublicElasticProxy()?->getAddress(),
            'default_query' => http_build_query($newsQuery),
            'hide_form' => TRUE,
            'max_results' => 3,
            'cardsWithBorders' => TRUE,
          ],
        ],
        'library' => [
          'helfi_toc/table_of_contents',
        ],
      ],
      '#toc_enabled' => TRUE,
      '#toc_title' => new TranslatableMarkup('On this page'),
      '#events_archive_url' => Url::fromRoute('helfi_etusivu.helsinki_near_you_events', options: [
        'query' => [
          'home_address' => $addressName,
        ],
      ]),
      '#events_section' => $this->buildEventsHtmxContainer($request, 3),
      '#news_archive_url' => $this->getInternalSearchLink(InternalSearchLink::NewsArchive, $newsQuery, $langcode),
      '#coordinates' => $address->location,
      '#title' => $this->t(
        'Helsinki near you: @address',
        ['@address' => $addressName],
        ['context' => 'Helsinki near you']
      ),
      '#nearby_neighbourhoods' => $neighborhoods,
      '#service_groups' => $this->buildServiceGroups($addressName, $langcode),
      '#parking_zone_section' => $this->buildParkingZoneHtmxContainer($request),
      '#parking_read_more_url' => InternalSearchLink::ResidentParking->getLinkTranslation($langcode),
      '#roadwork_archive_url' => $this->roadworkDataService->getSeeAllUrl($address, $langcode),
      '#roadwork_section' => $this->buildRoadworksHtmxContainer($request, 3),
      '#vehicle_removal_section' => $this->buildVehicleRemovalHtmxContainer($request, 3),
      '#feedback_archive_url' => Url::fromRoute('helfi_etusivu.helsinki_near_you_feedback', options: [
        'query' => ['home_address' => $addressName],
      ]),
      '#feedback_section' => $this->buildFeedbackHtmxContainer($request, 3),
      '#cache' => [
        'contexts' => ['url.query_args:home_address', 'url.query_args:debug'],
        'tags' => ['roadwork_section'],
      ],
    ];
  }

  /**
   * Add statistics to the build array.
   *
   * @phpstan-param array<string, mixed> $build
   */
  private function applyStatistics(Request $request, Location $location, array &$build) : void {
    // @todo UHF-13873: Remove query parameter check.
    if (!$request->query->has('debug')) {
      return;
    }

    try {
      $divisions = $this->serviceMap->getDivisions($location, ['statistical_district', 'sub_district']);
    }
    catch (ServiceMapException $e) {
      if (!$e->getPrevious() instanceof ConnectException) {
        Error::logException($this->logger, $e);
      }

      return;
    }

    try {
      $district = District::createFromDivisions($divisions);
    }
    catch (\InvalidArgumentException) {
      // The response is incomplete, leave the statistics out.
      return;
    }

    $langcode = $this->languageManager
      ->getCurrentLanguage()
      ->getId();

    $build += [
      '#statistics_district' => $district->getName($langcode),
      '#statistics_section' => $this->buildStatisticsHtmxContainer($request, $district),
    ];
  }

  /**
   * Builds service groups render array.
   *
   * @param string $addressName
   *   Current address.
   * @param string $langcode
   *   The langcode.
   *
   * @return array
   *   Render array.
   */
  public function buildServiceGroups(string $addressName, string $langcode) : array {
    $addressQuery = ['home_address' => $addressName];
    $viewsAddressQuery = ['address_search' => $addressName];

    return [
      [
        'title' => $this->t('Health is key', [], ['context' => 'Helsinki near you']),
        'service_links' => [
          [
            'link_label' => $this->t('Your health station', [], ['context' => 'Helsinki near you']),
            'link_url' => $this->getInternalSearchLink(InternalSearchLink::HealthStations, $addressQuery, $langcode),
          ],
          [
            'link_label' => $this->t('The maternity and child health clinic near you', [], ['context' => 'Helsinki near you']),
            'link_url' => $this->getInternalSearchLink(InternalSearchLink::ChildHealthStations, $addressQuery, $langcode),
          ],
        ],
      ],
      [
        'title' => $this->t('Grow and learn', [], ['context' => 'Helsinki near you']),
        'service_links' => [
          [
            'link_label' => $this->t('Your local school', [], ['context' => 'Helsinki near you']),
            'link_url' => $this->getInternalSearchLink(InternalSearchLink::Schools, $addressQuery, $langcode, 'helfi-school-search'),
          ],
          [
            'link_label' => $this->t('Playgrounds and family houses near you', [], ['context' => 'Helsinki near you']),
            'link_url' => $this->getInternalSearchLink(InternalSearchLink::PlaygroundsFamilyHouses, $viewsAddressQuery, $langcode, 'views-exposed-form-playground-search-block'),
          ],
          [
            'link_label' => $this->t('Daycare centres near you', [], ['context' => 'Helsinki near you']),
            'link_url' => $this->getInternalSearchLink(InternalSearchLink::Daycares, $viewsAddressQuery, $langcode, 'views-exposed-form-daycare-search-block'),
          ],
        ],
      ],
      [
        'title' => $this->t('Getting around the city', [], ['context' => 'Helsinki near you']),
        'service_links' => [
          [
            'link_label' => $this->t('Ploughing schedule', [], ['context' => 'Helsinki near you']),
            'link_url' => $this->getInternalSearchLink(InternalSearchLink::PlowingSchedules, ['address' => $addressName], $langcode, 'helfi-ploughing-schedule'),
          ],
          [
            'link_label' => $this->t('City bike stations and bikeracks on the map', [], ['context' => 'Helsinki near you']),
            'link_url' => ServiceMapLink::CityBikeStationsStands->getLink($addressName, $langcode),
          ],
        ],
      ],
      [
        'title' => $this->t('Urban development', [], ['context' => 'Helsinki near you']),
        'service_links' => [
          [
            'link_label' => $this->t('Upcoming street and park work on the map', [], ['context' => 'Helsinki near you']),
            'link_url' => ServiceMapLink::StreetParkProjects->getLink($addressName, $langcode),
          ],
          [
            'link_label' => $this->t('Plans under preparation on the map', [], ['context' => 'Helsinki near you']),
            'link_url' => ServiceMapLink::PlansInProcess->getLink($addressName, $langcode),
          ],
        ],
      ],
    ];
  }

  /**
   * Generate link to internal search with query params.
   *
   * @param \Drupal\helfi_etusivu\HelsinkiNearYou\Enum\InternalSearchLink $link
   *   Internal search link option.
   * @param array $query
   *   Query params for the link.
   * @param string $langcode
   *   The langcode.
   * @param string|null $anchor
   *   Anchor to add to the link.
   *
   * @return string
   *   The resulting link.
   */
  protected function getInternalSearchLink(
    InternalSearchLink $link,
    array $query,
    string $langcode,
    ?string $anchor = NULL,
  ) : string {

    $url = Url::fromUri(
      $link->getLinkTranslation($langcode),
      ['query' => $query],
    );

    return $url->toString() . ($anchor ? "#$anchor" : '');
  }

  /**
   * Get nearby news neighbourhoods.
   *
   * @param \Drupal\helfi_api_base\ServiceMap\DTO\Location $location
   *   The location.
   * @param string $langcode
   *   The language.
   *
   * @return \Drupal\Core\Entity\EntityInterface[]
   *   Helfi: news Neighbourhoods entities.
   */
  protected function getNearbyNewsNeighbourhoods(Location $location, string $langcode): array {
    $storage = $this->entityTypeManager()
      ->getStorage('helfi_news_neighbourhoods');
    $query = $storage
      ->getQuery();

    assert($query instanceof Query);
    $query->condition('location', [
      [$location->lon, $location->lat],
      [
        'unit' => 'km',
        'order' => 'asc',
        // 'arc' is more accurate but for city-scale distances,
        // the performance benefit of 'plane' is preferred.
        'distance_type' => 'plane',
        // What to do in case a field has several geo points.
        'mode' => 'min',
        // Unmapped field cause the search to fail.
        'ignore_unmapped' => FALSE,
      ],
    ], 'GEO_DISTANCE_SORT');

    $ids = $query
      ->range(length: 3)
      ->condition('search_api_language', $langcode)
      ->accessCheck(FALSE)
      ->execute();

    return $storage->loadMultiple($ids);
  }

}
