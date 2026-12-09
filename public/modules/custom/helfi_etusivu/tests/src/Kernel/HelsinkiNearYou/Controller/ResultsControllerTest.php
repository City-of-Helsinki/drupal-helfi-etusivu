<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Kernel\HelsinkiNearYou\Controller;

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\external_entities\Entity\ExternalEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\helfi_api_base\Environment\EnvironmentResolverInterface;
use Drupal\helfi_etusivu\HelsinkiNearYou\Controller\ResultsController;
use Drupal\helfi_paragraphs_news_list\Entity\ExternalEntity\Term;
use Drupal\helfi_api_base\ServiceMap\DTO\Address;
use Drupal\helfi_api_base\ServiceMap\DTO\Location;
use Drupal\helfi_api_base\ServiceMap\DTO\StreetName;
use Drupal\helfi_etusivu\HelsinkiNearYou\RoadworkData\RoadworkDataServiceInterface;
use Drupal\helfi_api_base\ServiceMap\ServiceMapException;
use Drupal\helfi_api_base\ServiceMap\ServiceMapInterface;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase;
use Drupal\Tests\helfi_platform_config\Traits\ElasticKernelTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Kernel test for HelsinkiNearYouController.
 */
#[Group('helfi_etusivu')]
#[RunTestsInSeparateProcesses]
class ResultsControllerTest extends KernelTestBase {

  use ElasticKernelTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'config_rewrite',
    'external_entities',
    'helfi_etusivu',
    'helfi_paragraphs_news_list',
    'helfi_platform_config',
    'user',
  ];

  /**
   * The controller to test.
   */
  protected ResultsController $controller;

  /**
   * Mocked ServiceMap.
   */
  protected ServiceMapInterface&MockObject $serviceMap;

  /**
   * The roadwork data service.
   *
   * @var \PHPUnit\Framework\MockObject\MockObject
   */
  protected MockObject $roadworkDataService;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Install only the external entity type used for nearby neighbourhoods.
    $config = (new FileStorage($this->getModulePath('helfi_paragraphs_news_list') . '/config/install'))
      ->read('external_entities.external_entity_type.helfi_news_neighbourhoods');
    $this->assertIsArray($config);
    ExternalEntityType::create($config)->save();

    $this->serviceMap = $this->createMock(ServiceMapInterface::class);
    $this->roadworkDataService = $this->createMock(RoadworkDataServiceInterface::class);

    $this->controller = new ResultsController(
      $this->serviceMap,
      $this->roadworkDataService,
      $this->container->get(LanguageManagerInterface::class),
      $this->container->get(EnvironmentResolverInterface::class),
      new NullLogger(),
    );

    // Nearby neighbourhoods are fetched from the news Elasticsearch index.
    // Each results page queries it, so queue enough responses for all of them.
    $this->mockEtusivuElasticClient(array_fill(0, 10, $this->createElasticsearchResponse([
      'hits' => [
        'hits' => [
          [
            '_source' => [
              'uuid_langcode' => ['neighbourhood-fi'],
              'uuid' => ['neighbourhood'],
              'name' => ['Kruununhaka'],
              'tid' => [123],
            ],
          ],
        ],
      ],
    ])));
  }

  /**
   * Tests the content() method.
   */
  public function testContent(): void {
    // Should redirect back when no address is supplied.
    $request = new Request();
    $redirect = $this->controller->content($request);
    $this->assertInstanceOf(RedirectResponse::class, $redirect);

    $badAddress = 'Nonexistant street';
    $validAddress = 'Kalevankatu 2';
    $failingAddress = 'Kotikatu 1';
    $addressTranslations = [
      'fi' => $validAddress,
    ];

    $this->serviceMap->expects(self::exactly(3))
      ->method('search')
      ->willReturnCallback(fn (string $address) => match ($address) {
        $failingAddress => throw new ServiceMapException('Timed out'),
        $validAddress => [
          new Address(
            StreetName::createFromArray($addressTranslations),
            Location::createFromArray([
              'coordinates' => [60.171, 24.934],
              'type' => 'Point',
            ]),
          ),
        ],
        default => [],
      });

    // Should redirect when the address is not found, or when the search fails.
    foreach ([$badAddress, $failingAddress] as $address) {
      $request->query = new InputBag([
        'home_address' => $address,
      ]);
      $badArgRedirect = $this->controller->content($request);
      $this->assertInstanceOf(RedirectResponse::class, $badArgRedirect, $address);
    }

    // Should return build array when address checks out.
    $request->query = new InputBag([
      'home_address' => $validAddress,
    ]);
    $build = $this->controller->content($request);
    $this->assertIsArray($build);
    $this->assertEquals('helsinki_near_you_results_page', $build['#theme']);
    $this->assertArrayHasKey(
      'helfi_news_archive',
      $build['#attached']['drupalSettings']
    );
    $this->assertEquals(4, count($build['#service_groups']));
    $this->assertSame([123], array_map(
      static fn (Term $term) => $term->getTid(),
      array_values($build['#nearby_neighbourhoods']),
    ));
    $this->assertSame(
      'neighbourhoods%5B0%5D=123',
      $build['#attached']['drupalSettings']['helfi_news_archive']['default_query'],
    );
    $this->assertEquals('helsinki_near_you_lazy_builder_preview', $build['#parking_zone_section']['#theme']);
    $this->assertStringContainsString('/parking/resident-parking', $build['#parking_read_more_url']);
  }

  /**
   * Tests that the statistics section is hidden.
   *
   * A district is found, but the section stays hidden without the debug query
   * parameter.
   *
   * @todo UHF-13873: Remove query parameter check.
   */
  public function testStatisticsHidden(): void {
    $this->serviceMap->method('search')
      ->willReturn([
        new Address(
          StreetName::createFromArray(['fi' => 'Kalevankatu 2']),
          Location::createFromArray([
            'coordinates' => [60.171, 24.934],
            'type' => 'Point',
          ]),
        ),
      ]);
    $this->serviceMap->method('getDivisions')
      ->willReturn([
        [
          'origin_id' => '0911101010',
          'type' => 'statistical_district',
          'name' => ['fi' => 'Kruununhaka'],
        ],
      ]);

    $build = $this->controller->content(new Request(['home_address' => 'Kalevankatu 2']));
    $this->assertIsArray($build);
    $this->assertArrayNotHasKey('#statistics_district', $build);
    $this->assertArrayNotHasKey('#statistics_section', $build);
  }

  /**
   * Tests the buildServiceGroups method.
   */
  public function testBuildServiceGroups() {
    $serviceGroups = $this->controller->buildServiceGroups('Kalevankatu 2', 'fi');
    $this->assertEquals(count($serviceGroups), 4);

    foreach ($serviceGroups as $group) {
      $this->assertInstanceOf(TranslatableMarkup::class, $group['title']);
      $this->assertArrayHasKey('service_links', $group);
      $this->assertIsArray($group['service_links']);

      foreach ($group['service_links'] as $link) {
        $this->assertArrayHasKey('link_label', $link);
        $this->assertArrayHasKey('link_url', $link);
        $this->assertInstanceOf(TranslatableMarkup::class, $link['link_label']);
        $this->assertIsString($link['link_url']);
      }
    }
  }

}
