<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Controller;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Site\Settings;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\LazyBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for the 'Helsinki near you' district statistics.
 */
final class StatisticsController extends ControllerBase {

  public function __construct(
    private readonly LazyBuilder $lazyBuilder,
  ) {
  }

  /**
   * The controller callback for 'htmx' response.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function htmx(Request $request): array {
    $areaCode = $request->query->get('district');
    $signature = $request->query->get('signature');

    if (
      !is_string($areaCode) ||
      !is_string($signature) ||
      !hash_equals(self::signAreaCode($areaCode), $signature)
    ) {
      return [
        '#cache' => [
          'max-age' => 0,
        ],
      ];
    }

    return $this->lazyBuilder->build($areaCode);
  }

  /**
   * Signs a district area code for the statistics htmx request.
   */
  public static function signAreaCode(string $areaCode) : string {
    return Crypt::hmacBase64($areaCode, Settings::getHashSalt() . 'helfi_etusivu:statistics:district');
  }

}
