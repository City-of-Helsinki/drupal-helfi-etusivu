<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Statistics;

use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\helfi_api_base\ServiceMap\DTO\Address;

/**
 * Builds the district statistics tiles for 'Helsinki near you'.
 */
final readonly class LazyBuilder implements TrustedCallbackInterface {

  /**
   * HDS icons.
   */
  private const array ICONS = [
    'population' => 'group',
    'migration' => 'globe',
    'households' => 'home-smoke',
  ];

  public function __construct(
    private StatisticsService $statisticsService,
  ) {
  }

  /**
   * A lazy-builder callback.
   *
   * @param \Drupal\helfi_api_base\ServiceMap\DTO\Address $address
   *   The address.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function build(Address $address) : array {
    $build = [
      '#cache' => [
        'max-age' => 0,
      ],
      '#theme' => 'helsinki_near_you_lazy_builder_content',
    ];

    try {
      $collection = $this->statisticsService->getStatistics($address);
    }
    catch (StatisticsException) {
      return $build + ['#has_error' => TRUE];
    }

    foreach ($collection->figures ?? [] as $figure) {
      if (!$figure->hasValue()) {
        continue;
      }

      $build['#content'][] = [
        '#theme' => 'helsinki_near_you_statistics_item',
        '#icon' => self::ICONS[$figure->key] ?? NULL,
        // Thousands are separated with a no-break space.
        '#value' => number_format($figure->value, thousands_separator: "\u{00A0}"),
        '#label' => $figure->label,
        '#period' => $figure->period,
      ];
    }

    // Every dataset failed, or the address is outside every district.
    if (empty($build['#content'])) {
      return $build + ['#has_error' => TRUE];
    }

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() : array {
    return ['build'];
  }

}
