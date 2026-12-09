<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Kernel\HelsinkiNearYou\Statistics;

use Drupal\helfi_etusivu\HelsinkiNearYou\Controller\StatisticsController;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use Drupal\Tests\helfi_etusivu\Traits\StatisticsResponseTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the district statistics HTMX controller.
 */
#[Group('helfi_etusivu')]
#[RunTestsInSeparateProcesses]
class StatisticsControllerTest extends KernelTestBase {

  use ApiTestTrait;
  use StatisticsResponseTrait;

  private const string AREA_CODE = '0913301102';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'helfi_etusivu',
    'system',
  ];

  /**
   * Tests that unsigned or tampered requests render nothing.
   */
  public function testInvalidRequest(): void {
    // Any HTTP request would fail the test, since no responses are queued.
    $this->setupMockHttpClient([]);
    $controller = StatisticsController::create($this->container);
    $empty = ['#cache' => ['max-age' => 0]];
    $signature = StatisticsController::signAreaCode(self::AREA_CODE);

    $requests = [
      'no parameters' => [],
      'no signature' => ['district' => self::AREA_CODE],
      'no district' => ['signature' => $signature],
      'wrong signature' => ['district' => self::AREA_CODE, 'signature' => 'invalid'],
      'signature of another district' => [
        'district' => '0911101010',
        'signature' => $signature,
      ],
    ];

    foreach ($requests as $message => $query) {
      $this->assertSame($empty, $controller->htmx(new Request($query)), $message);
    }
  }

  /**
   * Tests that a signed request renders the statistics.
   */
  public function testHtmx(): void {
    $this->setupMockHttpClient([
      $this->metadataResponse('Neljännesvuosi', ['2026Q2']),
      $this->valueResponse(9549),
      $this->metadataResponse('Vuosi', ['2024']),
      $this->valueResponse(51671),
      $this->metadataResponse('Vuosi', ['2025']),
      $this->valueResponse(5938),
    ]);
    $controller = StatisticsController::create($this->container);

    $build = $controller->htmx(new Request([
      'district' => self::AREA_CODE,
      'signature' => StatisticsController::signAreaCode(self::AREA_CODE),
    ]));

    $this->assertSame('helsinki_near_you_lazy_builder_content', $build['#theme']);
    $this->assertArrayNotHasKey('#has_error', $build);
    $this->assertCount(3, $build['#content']);
    $this->assertSame(
      ["9\u{00A0}549", "51\u{00A0}671", "5\u{00A0}938"],
      array_column($build['#content'], '#value'),
    );
    $this->assertSame('2026Q2', $build['#content'][0]['#period']);
  }

}
