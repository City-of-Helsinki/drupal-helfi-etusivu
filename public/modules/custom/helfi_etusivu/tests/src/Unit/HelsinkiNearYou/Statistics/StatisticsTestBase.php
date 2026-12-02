<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Unit\HelsinkiNearYou\Statistics;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\MemoryBackend;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\UnitTestCase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use Drupal\Tests\helfi_etusivu\Traits\StatisticsResponseTrait;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\JsonClient;
use GuzzleHttp\ClientInterface;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Base class for statistics unit tests.
 */
abstract class StatisticsTestBase extends UnitTestCase {

  use ApiTestTrait;
  use ProphecyTrait;
  use StatisticsResponseTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp() : void {
    parent::setUp();

    // Labels are cast to strings, which needs the translation service. The
    // stub returns the source strings untranslated.
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Constructs a JSON client backed by the given HTTP client.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\Core\Cache\MemoryBackend|null $cache
   *   The cache backend, or NULL for an empty one.
   * @param int $requestTime
   *   The request time.
   *
   * @return \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\JsonClient
   *   The JSON client.
   */
  protected function getJsonClient(ClientInterface $httpClient, ?MemoryBackend $cache = NULL, int $requestTime = 1757980800) : JsonClient {
    $time = $this->prophesize(TimeInterface::class);
    $time->getRequestTime()->willReturn($requestTime);

    return new JsonClient(
      $httpClient,
      $cache ?? new MemoryBackend($time->reveal()),
      $time->reveal(),
      15,
    );
  }

  /**
   * Asserts a label is set and returns its source string.
   *
   * The string translation stub returns source strings as they are.
   *
   * @param string|null $label
   *   The label or unit.
   *
   * @return string
   *   The untranslated source string.
   */
  protected function untranslated(?string $label) : string {
    $this->assertIsString($label);

    return $label;
  }

}
