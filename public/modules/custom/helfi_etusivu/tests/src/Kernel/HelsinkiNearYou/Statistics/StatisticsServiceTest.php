<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Kernel\HelsinkiNearYou\Statistics;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\StatisticsService;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the container-wired statistics service against mocked responses.
 *
 * The service's own branching is covered by the unit test; this asserts that
 * the wiring holds and that a real response shape maps all the way through.
 */
#[Group('helfi_etusivu')]
#[RunTestsInSeparateProcesses]
class StatisticsServiceTest extends KernelTestBase {

  use ApiTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'helfi_etusivu',
    'system',
  ];

  /**
   * Tests fetching every figure of a district.
   */
  public function testGetStatistics() : void {
    $this->setupMockHttpClient([
      $this->metadataResponse('Neljännesvuosi', ['2026Q2']),
      $this->valueResponse(9549),
      $this->metadataResponse('Vuosi', ['2024']),
      $this->valueResponse(51671),
      $this->metadataResponse('Vuosi', ['2025']),
      $this->valueResponse(5938),
    ]);

    $collection = $this->container->get(StatisticsService::class)
      ->getStatistics('0913301102');

    $this->assertSame('0913301102', $collection->areaCode);

    $this->assertSame(['population', 'migration', 'households'], array_keys($collection->figures));
    $this->assertSame(9549.0, $collection->figures['population']->value);
    $this->assertSame('2026Q2', $collection->figures['population']->period);
    $this->assertSame(51671.0, $collection->figures['migration']->value);
    $this->assertSame(5938.0, $collection->figures['households']->value);
    $this->assertSame('Households', $this->untranslated($collection->figures['households']->label));
  }

  /**
   * Tests that one failing dataset does not lose the others.
   */
  public function testPartialFailure() : void {
    $this->setupMockHttpClient([
      $this->metadataResponse('Neljännesvuosi', ['2026Q2']),
      $this->valueResponse(9549),
      // The migration table metadata request fails.
      new Response(500),
      $this->metadataResponse('Vuosi', ['2025']),
      $this->valueResponse(5938),
    ]);

    $collection = $this->container->get(StatisticsService::class)
      ->getStatistics('0913301102');

    $this->assertSame(['population', 'households'], array_keys($collection->figures));
    $this->assertSame(9549.0, $collection->figures['population']->value);
    $this->assertSame(5938.0, $collection->figures['households']->value);
  }

  /**
   * Asserts a label is translatable and returns its source string.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The label or unit.
   *
   * @return string
   *   The untranslated source string.
   */
  private function untranslated(string|TranslatableMarkup|null $label) : string {
    $this->assertInstanceOf(TranslatableMarkup::class, $label);

    return $label->getUntranslatedString();
  }

  /**
   * Builds a table metadata response.
   *
   * @param string $variable
   *   The period variable.
   * @param array<string> $values
   *   The period values.
   *
   * @return \GuzzleHttp\Psr7\Response
   *   The response.
   */
  private function metadataResponse(string $variable, array $values) : Response {
    return new Response(200, body: json_encode([
      'title' => 'Test table',
      'variables' => [['code' => $variable, 'text' => $variable, 'values' => $values]],
    ], JSON_THROW_ON_ERROR));
  }

  /**
   * Builds a single cell dataset response.
   *
   * @param mixed $value
   *   The value.
   *
   * @return \GuzzleHttp\Psr7\Response
   *   The response.
   */
  private function valueResponse(mixed $value) : Response {
    return new Response(200, body: json_encode([
      'id' => ['Alue', 'Vuosi', 'Tiedot'],
      'size' => [1, 1, 1],
      'value' => [$value],
    ], JSON_THROW_ON_ERROR));
  }

}
