<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Statistics;

use Drupal\Core\Utility\Error;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\Collection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Produces neighbourhood statistics for an address.
 *
 * The district is required, the datasets are not: each is fetched on its own
 * so that one failure still leaves the others available.
 */
readonly class StatisticsService {

  public function __construct(
    private StatisticsClientInterface $client,
    #[Autowire(service: 'logger.channel.helfi_etusivu')]
    private LoggerInterface $logger,
  ) {
  }

  /**
   * Gets the statistics of the district.
   *
   * @param string $areaCode
   *   The area code.
   *
   * @return \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\Collection
   *   The statistics.
   *
   * @throws \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\StatisticsException
   *   Thrown when the district cannot be resolved.
   */
  public function getStatistics(string $areaCode) : Collection {
    $datasets = [
      'population' => fn () => $this->client->getPopulation($areaCode),
      'migration' => fn () => $this->client->getNetMigration($areaCode),
      'households' => fn () => $this->client->getHouseholds($areaCode),
    ];

    $figures = [];
    foreach ($datasets as $key => $callback) {
      try {
        $figures[$key] = $callback();
      }
      catch (StatisticsException $e) {
        Error::logException($this->logger, $e);
      }
    }

    return new Collection($areaCode, $figures);
  }

}
