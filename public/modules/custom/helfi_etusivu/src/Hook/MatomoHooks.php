<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\helfi_api_base\Environment\EnvironmentEnum;
use Drupal\helfi_api_base\Environment\EnvironmentResolverInterface;
use Drupal\helfi_etusivu\HelsinkiNearYou\Enum\RouteInformationEnum;

/**
 * Matomo analytics hook implementations.
 */
final readonly class MatomoHooks {

  public function __construct(
    private RouteMatchInterface $routeMatch,
    private EnvironmentResolverInterface $environmentResolver,
  ) {
  }

  /**
   * Implements hook_js_settings_alter().
   *
   * Treat helsinki-near-you routes like other core sites in regard to Matomo.
   * hdbt/matomo.js adds both frontpage's code and matomo_site_id if that is
   * different from frontpage's matomo_site_id. So altering id will make script
   * add both codes. Note: only helsinki-near-you routes are enumerated, so we
   * rely on any other route returning "null".
   *
   * @param array<string, mixed> $settings
   *   The JavaScript settings.
   */
  #[Hook('js_settings_alter')]
  public function jsSettingsAlter(array &$settings): void {
    $route = $this->routeMatch->getRouteName();

    if (empty($settings['matomo_site_id']) || !$route || !RouteInformationEnum::fromRoute($route)) {
      return;
    }

    $environment = $this->environmentResolver
      ->getActiveEnvironmentName();
    $settings['matomo_site_id'] = $environment === EnvironmentEnum::Prod->value ? '1317' : '1320';
  }

}
