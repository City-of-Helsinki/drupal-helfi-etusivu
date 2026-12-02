<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Controller;

use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\District;
use Symfony\Component\HttpFoundation\Request;

/**
 * A trait to manage lazy builder items.
 */
trait HtmxContainerTrait {

  /**
   * Constructs a render array for events.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param int|null $limit
   *   The number of items to show.
   *
   * @return array
   *   The events render array.
   */
  protected function buildEventsHtmxContainer(Request $request, ?int $limit = NULL) : array {
    return $this->buildHtmxRenderArray(
      'helfi_etusivu.helsinki_near_you_events_htmx',
      $request,
      $limit,
    );
  }

  /**
   * Constructs a HTMX render array.
   *
   * @param string $route
   *   The htmx route.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param int|null $limit
   *   The limit.
   * @param \Drupal\Core\Template\Attribute|null $attributes
   *   The preview attributes or null.
   * @param string|null $searchingLabel
   *   The label shown on ghost cards while loading, or null.
   * @param array<string, string> $query
   *   Extra query parameters for the htmx request.
   *
   * @return array
   *   The htmx render array.
   */
  protected function buildHtmxRenderArray(string $route, Request $request, ?int $limit = NULL, ?Attribute $attributes = NULL, ?string $searchingLabel = NULL, array $query = []): array {
    $htmx = new Htmx();
    $htmx->get(new Url($route, options: [
      'query' => array_merge(['limit' => $limit], $request->query->all(), $query),
    ]))
      ->trigger('load');

    $build = [
      '#theme' => 'helsinki_near_you_lazy_builder_preview',
      '#num_items' => $limit,
      '#preview_attributes' => $attributes,
      '#searching_label' => $searchingLabel,
    ];
    $htmx->applyTo($build);
    return $build;
  }

  /**
   * Constructs a render array for feedback items.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param int|null $limit
   *   The item limit.
   * @param string|null $searchingLabel
   *   The label shown on ghost cards while loading, or null.
   *
   * @return array
   *   The render array.
   */
  protected function buildFeedbackHtmxContainer(Request $request, ?int $limit = NULL, ?string $searchingLabel = NULL) : array {
    return $this->buildHtmxRenderArray(
      'helfi_etusivu.helsinki_near_you_feedback_htmx',
      $request,
      $limit,
      NULL,
      $searchingLabel,
    );
  }

  /**
   * Constructs a render array for the resident parking zone.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function buildParkingZoneHtmxContainer(Request $request) : array {
    return $this->buildHtmxRenderArray(
      'helfi_etusivu.helsinki_near_you_parking_zone_htmx',
      $request,
      1,
      new Attribute([
        'class' => ['card--border'],
      ]),
    );
  }

  /**
   * Constructs a render array for roadwork items.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param int|null $limit
   *   The number of items to show.
   * @param string|null $searchingLabel
   *   The label shown on ghost cards while loading, or null.
   *
   * @return array
   *   The render array.
   */
  protected function buildRoadworksHtmxContainer(Request $request, ?int $limit = NULL, ?string $searchingLabel = NULL) : array {
    return $this->buildHtmxRenderArray(
      'helfi_etusivu.helsinki_near_you_roadworks_htmx',
      $request,
      $limit,
      new Attribute([
        'class' => ['card--ghost--no-image'],
      ]),
      $searchingLabel,
    );
  }

  /**
   * Constructs a render array for vehicle removal items.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param int|null $limit
   *   The limit.
   * @param string|null $searchingLabel
   *   The label shown on ghost cards while loading, or null.
   *
   * @return array<mixed>
   *   The render array.
   */
  protected function buildVehicleRemovalHtmxContainer(Request $request, ?int $limit = NULL, ?string $searchingLabel = NULL) : array {
    return $this->buildHtmxRenderArray(
      'helfi_etusivu.helsinki_near_you_vehicle_removal_htmx',
      $request,
      $limit,
      NULL,
      $searchingLabel,
    );
  }

  /**
   * Constructs a render array for the district statistics.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param \Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO\District $district
   *   The district.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function buildStatisticsHtmxContainer(Request $request, District $district) : array {
    return $this->buildHtmxRenderArray(
      'helfi_etusivu.helsinki_near_you_statistics_htmx',
      $request,
      3,
      new Attribute(),
      // The district is already resolved for the section title, so it is
      // passed along to save the htmx request from resolving it again. The
      // area code ends up in upstream API requests and cache keys, so it is
      // signed to make the htmx route accept only codes resolved here.
      query: [
        'district' => $district->code,
        'signature' => StatisticsController::signAreaCode($district->code),
      ],
    );
  }

}
