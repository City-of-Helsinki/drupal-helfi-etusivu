<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\helfi_api_base\ServiceMap\ServiceMapException;
use Drupal\helfi_api_base\ServiceMap\ServiceMapInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Search form for near you page.
 */
abstract class SearchFormBase extends FormBase {

  public function __construct(
    protected readonly ServiceMapInterface $serviceMap,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) : static {
    return new static(
      $container->get(ServiceMapInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() : string {
    return 'helfi_etusivu_near_you';
  }

  /**
   * Gets the redirect route.
   *
   * @return string
   *   The route.
   */
  abstract protected function getRedirectRoute() : string;

  /**
   * Gets the accessible name for the search landmark.
   *
   * Each form must provide a unique label so that screen reader users can
   * tell multiple search landmarks on the same page apart. The label should
   * not contain the word "search", as the role is announced already.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The label.
   */
  abstract protected function getSearchLandmarkLabel() : TranslatableMarkup|string;

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) : array {
    $form['#attributes'] = [
      'class' => ['hdbt-search__form helfi-etusivu-near-you-form'],
      'novalidate' => TRUE,
      'role' => 'search',
      'aria-label' => $this->getSearchLandmarkLabel(),
    ];
    $form['home_address'] = [
      '#placeholder' => $this->t('For example, Kotikatu 1', [], ['context' => 'Helsinki near you']),
      '#title' => $this->t('Street address', [], ['context' => 'Helsinki near you']),
      '#default_value' => $this->getRequest()?->query->get('home_address', ''),
      '#type' => 'helfi_location_autocomplete',
      '#autocomplete_route_name' => 'helfi_api_base.location_autocomplete',
      '#wrapper_attributes' => [
        'class' => [
          'helfi-etusivu-near-you-form__address-input',
        ],
      ],
      '#attributes' => [
        'aria-describedby' => 'js-address-not-found-error js-address-mandatory-error js-locate-error',
      ],
      '#error_no_message' => TRUE,
    ];

    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = [
      '#attributes' => [
        'class' => [
          'hds-button',
          'hds-button--primary',
          'hdbt__form-submit',
        ],
      ],
      '#type' => 'submit',
      '#value' => $this->t('Search', [], ['context' => 'Helsinki near you']),
    ];

    return $form;
  }

  /**
   * Validates the form.
   */
  public function validateForm(array &$form, FormStateInterface $form_state) : void {
    parent::validateForm($form, $form_state);

    $address = $form_state->getValue('home_address');

    if (!$address) {
      $form_state->setErrorByName(
       'home_address',
       $this->t('Street address is required.', [], ['context' => 'Helsinki near you']),
      );
      return;
    }

    try {
      $found = (bool) $this->serviceMap->search(urldecode($address));
    }
    catch (ServiceMapException) {
      $found = FALSE;
    }

    if (!$found) {
      $form['home_address']['#error_title'] = $this->t(
        'No results found for this street address',
        [],
        ['context' => 'Address search error message']
      );
      $form_state->setErrorByName(
        'home_address',
        $this->t(
          'Please check that the address you entered is correct or try another nearby address. 
          The search function suggests alternatives as you start typing.',
          [],
          ['context' => 'Address search error message']
        )
      );
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $form_state->setRedirect($this->getRedirectRoute(), ['home_address' => $form_state->getValue('home_address')]);
  }

}
