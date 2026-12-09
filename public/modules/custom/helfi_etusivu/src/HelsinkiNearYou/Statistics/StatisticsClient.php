<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Statistics;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\helfi_api_base\Cache\CacheKeyTrait;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\Figure;
use GuzzleHttp\RequestOptions;

/**
 * Fetches neighbourhood statistics from the Aluesarjat PxWeb API.
 *
 * Only the Finnish database is queried: the sv and en trees do not contain
 * these tables and respond with HTTP 400. Values are numbers, and labels are
 * mapped from the PxWeb variable values rather than read from the response.
 */
final readonly class StatisticsClient implements StatisticsClientInterface {

  use CacheKeyTrait;

  private const string BASE_URL = 'https://stat.hel.fi/api/v1/fi/Aluesarjat/';

  private const string TABLE_POPULATION = 'vrm/ennak/alu_ennak_001b.px';

  private const string TABLE_INCOME = 'tul/vatul/alu_vatul_011r.px';

  private const string TABLE_MIGRATION = 'vrm/vamuu/alu_vamuu_010g.px';

  private const string TABLE_DWELLINGS = 'asu/askan/alu_askan_005l.px';

  private const string TABLE_HOUSEHOLDS = 'asu/asas/alu_asas_005d.px';

  /**
   * Response cache lifetime.
   *
   * The source data changes quarterly at most, and the API's rate limits are
   * undocumented.
   */
  private const int TTL = 86400;

  private const array CONTEXT = ['context' => 'Helsinki near you'];

  public function __construct(
    private JsonClient $client,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function getPopulation(string $areaCode) : Figure {
    $period = $this->getLatestPeriod(self::TABLE_POPULATION, 'Neljännesvuosi');

    $dataset = $this->query(self::TABLE_POPULATION, [
      $this->selection('Osa-alue', [$areaCode]),
      $this->selection('Ikä', ['all']),
      $this->selection('Tiedot', ['enn']),
      $this->selection('Neljännesvuosi', [$period]),
    ]);

    return new Figure(
      key: 'population',
      label: (string) new TranslatableMarkup('Preliminary population', [], self::CONTEXT),
      value: $dataset->value(),
      unit: (string) new TranslatableMarkup('people', [], self::CONTEXT),
      period: $period,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getAverageIncome(string $areaCode) : Figure {
    $period = $this->getLatestPeriod(self::TABLE_INCOME, 'Vuosi');

    $dataset = $this->query(self::TABLE_INCOME, [
      $this->selection('Alue', [$areaCode]),
      $this->selection('Vuosi', [$period]),
      $this->selection('Tiedot', ['valtve_ka']),
    ]);

    return new Figure(
      key: 'income',
      label: (string) new TranslatableMarkup('State-taxable income, average', [], self::CONTEXT),
      value: $dataset->value(),
      unit: (string) new TranslatableMarkup('euros', [], self::CONTEXT),
      period: $period,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDwellings(string $areaCode) : Figure {
    $period = $this->getLatestPeriod(self::TABLE_DWELLINGS, 'Vuosi');

    $dataset = $this->query(self::TABLE_DWELLINGS, [
      $this->selection('Alue', [$areaCode]),
      $this->selection('Vuosi', [$period]),
      // 'ALL' is the variable's own total, so totals never have to be summed
      // from cells that may be suppressed.
      $this->selection('Talotyyppi', ['ALL', '1', '2', '3', '4']),
      $this->selection('Valmistumisvuosi', ['*'], filter: 'all'),
    ]);

    $types = $dataset->categories('Talotyyppi');
    $years = $dataset->categories('Valmistumisvuosi');
    $unit = (string) new TranslatableMarkup('dwellings', [], self::CONTEXT);

    $total = NULL;
    $breakdown = [];

    foreach ($types as $typeIndex => $typeKey) {
      $byYear = [];
      $typeTotal = NULL;

      foreach ($years as $yearIndex => $yearKey) {
        $value = $dataset->value([
          'Talotyyppi' => $typeIndex,
          'Valmistumisvuosi' => $yearIndex,
        ]);

        if ($yearKey === 'ALL') {
          $typeTotal = $value;
          continue;
        }

        $byYear[] = new Figure(
          key: $yearKey,
          label: $this->completionYearLabel($yearKey, $dataset->label('Valmistumisvuosi', $yearKey)),
          value: $value,
          unit: $unit,
          period: $period,
        );
      }

      if ($typeKey === 'ALL') {
        $total = $typeTotal;
        continue;
      }

      $breakdown[] = new Figure(
        key: $typeKey,
        label: $this->buildingTypeLabel($typeKey, $dataset->label('Talotyyppi', $typeKey)),
        value: $typeTotal,
        unit: $unit,
        period: $period,
        breakdown: $byYear,
      );
    }

    return new Figure(
      key: 'dwellings',
      label: (string) new TranslatableMarkup('Dwellings by building type and completion year', [], self::CONTEXT),
      value: $total,
      unit: $unit,
      period: $period,
      breakdown: $breakdown,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getNetMigration(string $areaCode) : Figure {
    $period = $this->getLatestPeriod(self::TABLE_MIGRATION, 'Vuosi');

    $dataset = $this->query(self::TABLE_MIGRATION, [
      $this->selection('Alue', [$areaCode]),
      $this->selection('Ikä', ['ALL']),
      // '5' is 'Kokonaisnettomuutto': moves in minus moves out, including
      // moves within the city.
      $this->selection('Tiedot', ['5']),
      $this->selection('Vuosi', [$period]),
    ]);

    return new Figure(
      key: 'migration',
      label: (string) new TranslatableMarkup('Net migration', [], self::CONTEXT),
      value: $dataset->value(),
      period: $period,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getHouseholds(string $areaCode) : Figure {
    $period = $this->getLatestPeriod(self::TABLE_HOUSEHOLDS, 'Vuosi');

    $dataset = $this->query(self::TABLE_HOUSEHOLDS, [
      $this->selection('Alue', [$areaCode]),
      $this->selection('Asuntokunnan koko', ['ALL']),
      $this->selection('Tiedot', ['lkm_askun']),
      $this->selection('Vuosi', [$period]),
    ]);

    return new Figure(
      key: 'households',
      label: (string) new TranslatableMarkup('Households', [], self::CONTEXT),
      value: $dataset->value(),
      period: $period,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getLatestPeriod(string $table, string $variable) : string {
    $key = $this->getCacheKey('helfi_etusivu:statistics:meta', [$table]);
    $data = $this->client->request($key, self::TTL, 'GET', self::BASE_URL . $table);

    foreach ($data['variables'] ?? [] as $candidate) {
      if (($candidate['code'] ?? NULL) !== $variable) {
        continue;
      }
      $values = $candidate['values'] ?? [];

      if ($latest = end($values)) {
        return (string) $latest;
      }
    }

    throw new StatisticsException(
      sprintf('Table "%s" has no values for period variable "%s".', $table, $variable)
    );
  }

  /**
   * Runs a json-stat2 query against a table.
   *
   * @param string $table
   *   The table path.
   * @param array<int, array<string, mixed>> $query
   *   The query selections.
   *
   * @return \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\JsonStat2
   *   The dataset.
   *
   * @throws \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\StatisticsException
   *   Thrown when the request fails.
   */
  private function query(string $table, array $query) : JsonStat2 {
    $body = [
      'query' => $query,
      'response' => ['format' => 'json-stat2'],
    ];
    $key = $this->getCacheKey('helfi_etusivu:statistics:query', [$table, $query]);

    return new JsonStat2($this->client->request(
      $key,
      self::TTL,
      'POST',
      self::BASE_URL . $table,
      [RequestOptions::JSON => $body],
    ));
  }

  /**
   * Builds one PxWeb query selection.
   *
   * @param string $code
   *   The variable code.
   * @param array<string> $values
   *   The selected values.
   * @param string $filter
   *   The PxWeb filter, 'item' or 'all'.
   *
   * @return array<string, mixed>
   *   The selection.
   */
  private function selection(string $code, array $values, string $filter = 'item') : array {
    return [
      'code' => $code,
      'selection' => ['filter' => $filter, 'values' => $values],
    ];
  }

  /**
   * Returns the label for a building type.
   *
   * @param string $key
   *   The Talotyyppi value.
   * @param string|null $fallback
   *   The dataset's own label, used if the variable gains a new value.
   *
   * @return string
   *   The label.
   */
  private function buildingTypeLabel(string $key, ?string $fallback) : string {
    // The strings have to be literals here, or they are not extractable for
    // translation.
    return match ($key) {
      '1' => (string) new TranslatableMarkup('Detached and semi-detached houses', [], self::CONTEXT),
      '2' => (string) new TranslatableMarkup('Terraced houses', [], self::CONTEXT),
      '3' => (string) new TranslatableMarkup('Blocks of flats', [], self::CONTEXT),
      '4' => (string) new TranslatableMarkup('Other buildings', [], self::CONTEXT),
      default => $fallback ?? $key,
    };
  }

  /**
   * Returns the label for a completion year bucket.
   *
   * @param string $key
   *   The Valmistumisvuosi value.
   * @param string|null $fallback
   *   The dataset's own label.
   *
   * @return string
   *   The label. Year ranges read the same in every language and are used as
   *   they come.
   */
  private function completionYearLabel(string $key, ?string $fallback) : string {
    // '9999' is the bucket for an unknown completion year.
    if ($key === '9999') {
      return (string) new TranslatableMarkup('Unknown', [], self::CONTEXT);
    }

    return $fallback ?? $key;
  }

}
