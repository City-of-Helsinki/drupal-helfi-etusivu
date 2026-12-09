<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Unit\Hook;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\helfi_api_base\Environment\EnvironmentEnum;
use Drupal\helfi_api_base\Environment\Project;
use Drupal\helfi_etusivu\Hook\MatomoHooks;
use Drupal\Tests\UnitTestCase;
use Drupal\Tests\helfi_api_base\Traits\EnvironmentResolverTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Tests Matomo site id alteration for Helsinki near you routes.
 */
#[Group('helfi_etusivu')]
#[CoversClass(MatomoHooks::class)]
class MatomoHooksTest extends UnitTestCase {

  use EnvironmentResolverTrait;
  use ProphecyTrait;

  /**
   * Builds the system under test.
   *
   * @param string|null $routeName
   *   The current route name.
   * @param \Drupal\helfi_api_base\Environment\EnvironmentEnum $environment
   *   The active environment.
   */
  private function getSut(?string $routeName, EnvironmentEnum $environment): MatomoHooks {
    $routeMatch = $this->prophesize(RouteMatchInterface::class);
    $routeMatch->getRouteName()->willReturn($routeName);

    return new MatomoHooks(
      $routeMatch->reveal(),
      $this->getEnvironmentResolver(Project::ETUSIVU, $environment),
    );
  }

  /**
   * Tests that Helsinki near you routes get their own Matomo site id.
   */
  #[DataProvider('nearYouProvider')]
  public function testNearYouRoutesAreAltered(string $route, EnvironmentEnum $environment, string $siteId, string $expected): void {
    $settings = [
      'matomo_site_id' => $siteId,
      'helfi_environment' => $environment->value,
    ];
    $this->getSut($route, $environment)->jsSettingsAlter($settings);

    $this->assertSame([
      'matomo_site_id' => $expected,
      'helfi_environment' => $environment->value,
    ], $settings);
  }

  /**
   * Data provider for testNearYouRoutesAreAltered().
   *
   * @return array<string, array{string, \Drupal\helfi_api_base\Environment\EnvironmentEnum, string, string}>
   *   The test cases.
   */
  public static function nearYouProvider(): array {
    return [
      'prod landing page' => ['helfi_etusivu.helsinki_near_you', EnvironmentEnum::Prod, '141', '1317'],
      'prod results' => ['helfi_etusivu.helsinki_near_you_results', EnvironmentEnum::Prod, '141', '1317'],
      'test events' => ['helfi_etusivu.helsinki_near_you_events', EnvironmentEnum::Test, '1292', '1320'],
      'stage roadworks' => ['helfi_etusivu.helsinki_near_you_roadworks', EnvironmentEnum::Stage, '1292', '1320'],
      'dev feedback' => ['helfi_etusivu.helsinki_near_you_feedback', EnvironmentEnum::Dev, '1292', '1320'],
      'local vehicle removal' => [
        'helfi_etusivu.helsinki_near_you_vehicle_removal',
        EnvironmentEnum::Local,
        '1292',
        '1320',
      ],
    ];
  }

  /**
   * Tests that settings are left untouched when the hook does not apply.
   *
   * @param string|null $route
   *   The current route name.
   * @param array<string, mixed> $settings
   *   The JavaScript settings.
   */
  #[DataProvider('unalteredProvider')]
  public function testSettingsAreNotAltered(?string $route, array $settings): void {
    $expected = $settings;
    $this->getSut($route, EnvironmentEnum::Prod)->jsSettingsAlter($settings);

    $this->assertSame($expected, $settings);
  }

  /**
   * Data provider for testSettingsAreNotAltered().
   *
   * @return array<string, array{string|null, array<string, mixed>}>
   *   The test cases.
   */
  public static function unalteredProvider(): array {
    return [
      'other route' => ['entity.node.canonical', ['matomo_site_id' => '141']],
      'near you admin settings' => ['helfi_etusivu.helsinki_near_you_settings', ['matomo_site_id' => '141']],
      'near you htmx fragment' => ['helfi_etusivu.helsinki_near_you_parking_zone_htmx', ['matomo_site_id' => '141']],
      'no route' => [NULL, ['matomo_site_id' => '141']],
      'tracking disabled, empty id' => ['helfi_etusivu.helsinki_near_you', ['matomo_site_id' => '']],
      'tracking disabled, missing id' => ['helfi_etusivu.helsinki_near_you', ['helfi_environment' => 'prod']],
    ];
  }

}
