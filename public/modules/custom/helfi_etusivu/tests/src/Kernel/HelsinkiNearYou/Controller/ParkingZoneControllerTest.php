<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Kernel\HelsinkiNearYou\Controller;

use Drupal\helfi_etusivu\HelsinkiNearYou\Controller\ParkingZoneController;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the resident parking zone HTMX controller.
 */
#[CoversClass(ParkingZoneController::class)]
#[Group('helfi_etusivu')]
#[RunTestsInSeparateProcesses]
class ParkingZoneControllerTest extends KernelTestBase {

  use ApiTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'helfi_etusivu',
    'system',
  ];

  /**
   * Tests the htmx() callback.
   */
  public function testHtmx(): void {
    $this->setupMockHttpClient([
      // Address search.
      new Response(body: (string) json_encode([
        'results' => [
          [
            'name' => ['fi' => 'Kolmas linja 10'],
            'location' => [
              'type' => 'Point',
              'coordinates' => [24.9496, 60.1849],
            ],
          ],
        ],
      ])),
      // Resident parking zone.
      new Response(body: (string) json_encode([
        'results' => [
          [
            'name' => ['fi' => 'Alppiharju'],
            'boundary' => [
              'coordinates' => [[[[24.94, 60.18], [24.96, 60.19], [24.95, 60.185]]]],
            ],
          ],
        ],
      ])),
    ]);
    $controller = ParkingZoneController::create($this->container);

    // Nothing is shown without an address, and the empty response varies by
    // query so it is not cached for every address.
    $this->assertEquals(['#cache' => ['contexts' => ['url.query_args']]], $controller->htmx(new Request()));

    $build = $controller->htmx(new Request(['home_address' => 'Kolmas linja 10']));
    $this->assertEquals('helsinki_near_you_parking_zone', $build['#content']['#theme']);
    $this->assertEquals('Alppiharju', $build['#content']['#name']);
  }

}
