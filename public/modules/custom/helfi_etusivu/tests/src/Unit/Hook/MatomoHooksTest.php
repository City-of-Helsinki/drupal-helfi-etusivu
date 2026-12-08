<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Unit\Hook;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\helfi_api_base\Environment\EnvironmentResolverInterface;
use Drupal\helfi_etusivu\Hook\MatomoHooks;
use Drupal\Tests\UnitTestCase;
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

  use ProphecyTrait;

  /**
   * Builds the system under test.
   *
   * @param string|null $routeName
   *   The current route name.
   * @param string $environment
   *   The active environment name.
   * @param bool $expectEnvironmentLookup
   *   Whether the environment resolver is expected to be called.
   */
  private function getSut(?string $routeName, string $environment, bool $expectEnvironmentLookup): MatomoHooks {
    $routeMatch = $this->prophesize(RouteMatchInterface::class);
    $routeMatch->getRouteName()->willReturn($routeName);

    $environmentResolver = $this->prophesize(EnvironmentResolverInterface::class);
    $environmentResolver->getActiveEnvironmentName()
      ->willReturn($environment)
      ->shouldBeCalledTimes($expectEnvironmentLookup ? 1 : 0);

    return new MatomoHooks($routeMatch->reveal(), $environmentResolver->reveal());
  }

  /**
   * Tests that Helsinki near you routes get their own Matomo site id.
   */
  #[DataProvider('nearYouProvider')]
  public function testNearYouRoutesAreAltered(string $route, string $environment, string $siteId, string $expected): void {
    $settings = [
      'matomo_site_id' => $siteId,
      'helfi_environment' => $environment,
    ];
    $this->getSut($route, $environment, TRUE)->jsSettingsAlter($settings);

    $this->assertSame([
      'matomo_site_id' => $expected,
      'helfi_environment' => $environment,
    ], $settings);
  }

  /**
   * Data provider for testNearYouRoutesAreAltered().
   *
   * @return array<string, array{string, string, string, string}>
   *   The test cases.
   */
  public static function nearYouProvider(): array {
    return [
      'prod landing page' => ['helfi_etusivu.helsinki_near_you', 'prod', '141', '1317'],
      'prod results' => ['helfi_etusivu.helsinki_near_you_results', 'prod', '141', '1317'],
      'test events' => ['helfi_etusivu.helsinki_near_you_events', 'test', '1292', '1320'],
      'stage roadworks' => ['helfi_etusivu.helsinki_near_you_roadworks', 'stage', '1292', '1320'],
      'dev feedback' => ['helfi_etusivu.helsinki_near_you_feedback', 'dev', '1292', '1320'],
      'local vehicle removal' => ['helfi_etusivu.helsinki_near_you_vehicle_removal', 'local', '1292', '1320'],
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
    $this->getSut($route, 'prod', FALSE)->jsSettingsAlter($settings);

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
