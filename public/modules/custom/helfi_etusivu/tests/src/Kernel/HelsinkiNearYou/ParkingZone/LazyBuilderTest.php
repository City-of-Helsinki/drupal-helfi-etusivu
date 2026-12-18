<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Kernel\HelsinkiNearYou\ParkingZone;

use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\helfi_api_base\ServiceMap\DTO\Address;
use Drupal\helfi_api_base\ServiceMap\DTO\Location;
use Drupal\helfi_api_base\ServiceMap\DTO\StreetName;
use Drupal\helfi_api_base\ServiceMap\ResidentParkingZoneService;
use Drupal\helfi_api_base\ServiceMap\ServiceMap;
use Drupal\helfi_etusivu\HelsinkiNearYou\ParkingZone\LazyBuilder;
use Drupal\helfi_etusivu\HelsinkiNearYou\ParkingZone\ResidentParkingPrice;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use Drupal\Tests\helfi_api_base\Traits\TestLoggerTrait;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;

/**
 * Tests resident parking zone lazy builder.
 */
#[CoversClass(LazyBuilder::class)]
#[CoversClass(ResidentParkingPrice::class)]
#[Group('helfi_etusivu')]
#[RunTestsInSeparateProcesses]
class LazyBuilderTest extends KernelTestBase {

  use ApiTestTrait;
  use TestLoggerTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'helfi_etusivu',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpMockLogger();
  }

  /**
   * Creates a Servicemap response with a resident parking zone division.
   *
   * @param string $name
   *   The zone name.
   * @param string $areaKey
   *   The zone area key.
   * @param float[]|null $bbox
   *   Extent of the zone boundary as [minLat, minLon, maxLat, maxLon], or NULL
   *   for a zone without a boundary.
   *
   * @return \GuzzleHttp\Psr7\Response
   *   The response.
   */
  private function zone(string $name, string $areaKey = 'J', ?array $bbox = [60.18, 24.93, 60.19, 24.95]): Response {
    $division = [
      'type' => 'resident_parking_zone',
      'name' => ['fi' => $name],
      'extra' => ['area_key' => $areaKey],
    ];

    if ($bbox) {
      [$minLat, $minLon, $maxLat, $maxLon] = $bbox;
      $division['boundary'] = [
        'type' => 'MultiPolygon',
        'coordinates' => [
          [
            [
              [$minLon, $minLat],
              [$maxLon, $minLat],
              [$maxLon, $maxLat],
              [$minLon, $maxLat],
              [$minLon, $minLat],
            ],
          ],
        ],
      ];
    }

    return new Response(body: (string) json_encode(['results' => [$division]]));
  }

  /**
   * Builds the render array with the given Servicemap response.
   *
   * @param \Psr\Http\Message\ResponseInterface|\GuzzleHttp\Exception\GuzzleException $response
   *   The Servicemap response, or an exception to throw from the HTTP client.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function build(ResponseInterface|GuzzleException $response): array {
    $languageManager = $this->container->get(LanguageManagerInterface::class);
    $client = $this->createMockHttpClient([$response]);
    $service = new ResidentParkingZoneService(new ServiceMap($client, $languageManager), $languageManager);

    $prices = $this->container->get(ResidentParkingPrice::class);
    $prices->setAll([
      'C' => ['price' => 64.5, 'electric_price' => 48.4],
      'J' => ['price' => 60, 'electric_price' => 45],
    ]);

    $sut = new LazyBuilder($service, $prices);

    return $sut->build(new Address(
      StreetName::createFromArray(['fi' => 'Kolmas linja 10']),
      new Location(60.1849, 24.9496, 'Point'),
    ));
  }

  /**
   * Parses the query of the map image URL.
   *
   * @param array<string, mixed> $build
   *   The render array.
   *
   * @return array<int|string, mixed>
   *   The query parameters.
   */
  private function getMapImageQuery(array $build): array {
    parse_str((string) parse_url($build['#content']['#map_image']['#uri'], PHP_URL_QUERY), $query);
    return $query;
  }

  /**
   * Tests the build() callback.
   */
  public function testBuild(): void {
    // A zone is shown as a card with a static map of the zone. Bounding boxes
    // both narrower and wider than the image are covered.
    foreach ([[60.18, 24.93, 60.19, 24.95], [60.18, 24.90, 60.19, 25.00]] as $bbox) {
      $build = $this->build($this->zone('Alppiharju', 'J', $bbox));

      $this->assertEquals(['max-age' => 0], $build['#cache']);
      $this->assertEquals('helsinki_near_you_lazy_builder_content', $build['#theme']);
      $this->assertArrayNotHasKey('#has_error', $build);

      $content = $build['#content'];
      $this->assertEquals('helsinki_near_you_parking_zone', $content['#theme']);
      $this->assertEquals('Alppiharju', $content['#name']);
      $this->assertEquals('J', $content['#area_key']);
      $this->assertStringStartsWith('https://palvelukartta.hel.fi/en/area?', $content['#map_url']);
      $this->assertEquals('imagecache_external_responsive', $content['#map_image']['#theme']);
      $this->assertEquals('card', $content['#map_image']['#responsive_image_style_id']);
      $this->assertEquals('Map of resident parking zone J, Alppiharju', (string) $content['#map_image']['#attributes']['alt']);
      $this->assertStringStartsWith('https://kartta.hel.fi/ws/geoserver/avoindata/wms?', $content['#map_image']['#uri']);

      $query = $this->getMapImageQuery($build);
      $this->assertEquals('GetMap', $query['REQUEST']);
      $this->assertEquals("INCLUDE;asukaspysakointitunnus='J'", $query['CQL_FILTER']);
      $this->assertEquals(',line', $query['STYLES']);

      // The map covers the whole zone with the 3:2 aspect ratio of the image.
      [$minLat, $minLon, $maxLat, $maxLon] = array_map('floatval', explode(',', $query['BBOX']));
      [$zoneMinLat, $zoneMinLon, $zoneMaxLat, $zoneMaxLon] = $bbox;
      $this->assertLessThanOrEqual($zoneMinLat, $minLat);
      $this->assertLessThanOrEqual($zoneMinLon, $minLon);
      $this->assertGreaterThanOrEqual($zoneMaxLat, $maxLat);
      $this->assertGreaterThanOrEqual($zoneMaxLon, $maxLon);

      $width = ($maxLon - $minLon) * cos(deg2rad(($minLat + $maxLat) / 2));
      $this->assertEqualsWithDelta(1.5, $width / ($maxLat - $minLat), 0.01);
    }

    // A zone that cannot be drawn is shown without a map.
    $responses = [
      'no area key' => $this->zone('Alppiharju', ''),
      'flat boundary' => $this->zone('Alppiharju', 'J', [60.18, 24.93, 60.18, 24.95]),
    ];
    foreach ($responses as $case => $response) {
      $build = $this->build($response);
      $this->assertEquals('Alppiharju', $build['#content']['#name']);
      $this->assertArrayNotHasKey('#map_image', $build['#content'], $case);
    }

    // Prices are shown with a decimal comma, whole euros without decimals.
    $price = $this->build($this->zone('Ullanlinna', 'C'))['#content']['#price'];
    $this->assertInstanceOf(TranslatableMarkup::class, $price);
    $this->assertEquals('64,50 €/month, fully electric vehicle 48,40 €/month', (string) $price);

    $price = $this->build($this->zone('Kallio', 'J'))['#content']['#price'];
    $this->assertEquals('60 €/month, fully electric vehicle 45 €/month', (string) $price);

    // Zones without a known price are shown without one.
    $build = $this->build($this->zone('Unknown', 'X'));
    $this->assertArrayNotHasKey('#price', $build['#content']);

    // An address without a zone, or with a zone without a boundary, is shown
    // without zone details.
    $responses = [
      'no zone' => new Response(body: (string) json_encode(['results' => []])),
      'no boundary' => $this->zone('Alppiharju', bbox: NULL),
    ];
    foreach ($responses as $case => $response) {
      $build = $this->build($response);
      $this->assertArrayNotHasKey('#has_error', $build, $case);
      $this->assertArrayNotHasKey('#has_error', $build);
      $this->assertEquals(['#theme' => 'helsinki_near_you_parking_zone'], $build['#content']);
    }

    // A failed lookup is shown as an error, but not logged.
    $request = new Request('GET', 'https://example.com');
    $failures = [
      'connection error' => new ConnectException('Timeout', $request),
      'client error' => new ClientException('Bad request', $request, new Response(400)),
    ];
    foreach ($failures as $case => $failure) {
      $build = $this->build($failure);
      $this->assertTrue($build['#has_error'], $case);
      $this->assertArrayNotHasKey('#content', $build, $case);
    }
  }

}
