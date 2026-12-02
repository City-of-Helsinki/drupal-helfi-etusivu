<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO;

/**
 * A DTO to store the statistics of one district.
 */
final readonly class Collection {

  /**
   * Constructs a new instance.
   *
   * @param string $areaCode
   *   The area code of the district the figures describe.
   * @param \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\Figure[] $figures
   *   The figures, keyed by machine name.
   */
  public function __construct(
    public string $areaCode,
    public array $figures,
  ) {
  }

}
