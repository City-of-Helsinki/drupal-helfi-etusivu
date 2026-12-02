<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Traits;

use GuzzleHttp\Psr7\Response;

/**
 * Builds mocked PxWeb responses for the statistics tests.
 */
trait StatisticsResponseTrait {

  /**
   * Builds a table metadata response with the given period values.
   *
   * @param string $variable
   *   The period variable code.
   * @param array<string> $values
   *   The period values, oldest first.
   *
   * @return \GuzzleHttp\Psr7\Response
   *   The response.
   */
  protected function metadataResponse(string $variable, array $values) : Response {
    return new Response(200, body: json_encode([
      'title' => 'Test table',
      'variables' => [
        ['code' => 'Alue', 'text' => 'Alue', 'values' => ['0911101010']],
        ['code' => $variable, 'text' => $variable, 'values' => $values],
      ],
    ], JSON_THROW_ON_ERROR));
  }

  /**
   * Builds a single cell json-stat2 dataset response.
   *
   * @param mixed $value
   *   The cell value.
   *
   * @return \GuzzleHttp\Psr7\Response
   *   The response.
   */
  protected function valueResponse(mixed $value) : Response {
    return new Response(200, body: json_encode([
      'id' => ['Alue', 'Vuosi', 'Tiedot'],
      'size' => [1, 1, 1],
      'value' => [$value],
    ], JSON_THROW_ON_ERROR));
  }

}
