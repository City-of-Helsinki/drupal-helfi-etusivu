<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\Kernel\HelsinkiNearYou\Form;

use Drupal\Core\Form\FormState;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\helfi_api_base\ServiceMap\ServiceMap;
use Drupal\helfi_etusivu\HelsinkiNearYou\Form\SearchFormBase;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Kernel tests for SearchFormBase.
 */
#[Group('helfi_etusivu')]
#[RunTestsInSeparateProcesses]
class SearchFormBaseTest extends KernelTestBase {

  use ApiTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'helfi_etusivu',
  ];

  /**
   * Creates a concrete instance of the abstract SearchFormBase.
   *
   * @param \Psr\Http\Message\ResponseInterface[]|\GuzzleHttp\Exception\GuzzleException[] $responses
   *   The mocked Servicemap responses.
   */
  private function createForm(array $responses = []): SearchFormBase {
    $serviceMap = new ServiceMap(
      $this->createMockHttpClient($responses),
      $this->container->get(LanguageManagerInterface::class),
    );

    return new class($serviceMap) extends SearchFormBase {

      /**
       * {@inheritdoc}
       */
      protected function getRedirectRoute(): string {
        return 'helfi_etusivu.near_you';
      }

      /**
       * {@inheritdoc}
       */
      protected function getSearchLandmarkLabel(): string {
        return 'Test landmark';
      }

      /**
       * {@inheritdoc}
       */
      public function getFormId(): string {
        return 'test_search_form';
      }

    };
  }

  /**
   * Tests that buildForm returns expected structure.
   */
  public function testBuildFormStructure(): void {
    $form = $this->createForm();

    $formState = new FormState();
    $built = $form->buildForm([], $formState);

    $this->assertArrayHasKey('home_address', $built);
    $this->assertSame('helfi_location_autocomplete', $built['home_address']['#type']);
    $this->assertArrayHasKey('submit', $built['actions']);
    $this->assertSame('submit', $built['actions']['submit']['#type']);
    $this->assertContains('novalidate', array_keys($built['#attributes']));
    $this->assertSame('search', $built['#attributes']['role']);
    $this->assertSame('Test landmark', $built['#attributes']['aria-label']);
  }

  /**
   * Tests that an empty address triggers a validation error.
   */
  public function testValidateFormEmptyAddress(): void {
    // No responses: a request would fail the test.
    $form = $this->createForm();
    $formState = new FormState();
    $formState->setValue('home_address', '');

    $built = $form->buildForm([], $formState);
    $form->validateForm($built, $formState);

    $errors = $formState->getErrors();
    $this->assertArrayHasKey('home_address', $errors);
    $this->assertArrayNotHasKey('#error_title', $built['home_address']);
  }

  /**
   * Tests that an unresolvable address or a failing search is an error.
   */
  #[TestWith(['{"results": []}'], 'no results')]
  #[TestWith([''], 'search failure')]
  public function testValidateFormAddressNotFound(string $body): void {
    $form = $this->createForm([new Response(body: $body)]);
    $formState = new FormState();
    $formState->setValue('home_address', 'Nonexistent Street 99');

    $built = $form->buildForm([], $formState);
    $form->validateForm($built, $formState);

    $errors = $formState->getErrors();
    $this->assertArrayHasKey('home_address', $errors);
    $this->assertSame('No results found for this street address', (string) $built['home_address']['#error_title']);
  }

  /**
   * Tests that a valid address passes validation.
   */
  public function testValidateFormValidAddress(): void {
    $form = $this->createForm([
      new Response(body: (string) json_encode([
        'results' => [
          [
            'name' => ['fi' => 'Kotikatu 1'],
            'location' => ['coordinates' => [24.934, 60.171], 'type' => 'Point'],
          ],
        ],
      ])),
    ]);
    $formState = new FormState();
    $formState->setValue('home_address', 'Kotikatu 1');

    $built = $form->buildForm([], $formState);
    $form->validateForm($built, $formState);

    $this->assertEmpty($formState->getErrors());
  }

  /**
   * Tests that submitForm sets the redirect correctly.
   */
  public function testSubmitFormSetsRedirect(): void {
    $form = $this->createForm();

    $formState = new FormState();
    $formState->setValue('home_address', 'Kotikatu 1');

    $built = $form->buildForm([], $formState);
    $form->submitForm($built, $formState);

    $redirect = $formState->getRedirect();
    $this->assertNotNull($redirect);
    // Url object: check route name and parameters.
    $this->assertSame('helfi_etusivu.near_you', $redirect->getRouteName());
    $this->assertSame('Kotikatu 1', $redirect->getRouteParameters()['home_address']);
  }

}
