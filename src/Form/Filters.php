<?php

namespace Drupal\visualizations\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Keeps filters in the URL and starts new searches on page one.
 */
final class Filters extends FormBase {

  /**
   * Constructs the form with the installed providers and languages.
   */
  public function __construct(protected array $types = [], protected array $languages = []) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_filters';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $query = $this->getRequest()->query;
    $form['#attributes']['class'][] = 'form--inline';
    $form['title'] = [
      '#type' => 'search',
      '#title' => $this->t('Page title'),
      '#description' => $this->t('Enter part of a page title. Leave this blank to include every matching page.'),
      '#size' => 28,
      '#default_value' => $query->get('title', ''),
    ];
    $form['type'] = [
      '#type' => 'select',
      '#title' => $this->t('Visualization type'),
      '#description' => $this->t('Choose one type to narrow the list. Select All types to include every provider.'),
      '#options' => $this->types,
      '#empty_option' => $this->t('All types'),
      '#default_value' => $query->get('type', ''),
    ];
    if ($this->languages) {
      $form['langcode'] = [
        '#type' => 'select',
        '#title' => $this->t('Language'),
        '#description' => $this->t('Choose a language to search for translated titles. By default, the report uses the original title of each page.'),
        '#options' => $this->languages,
        '#empty_option' => $this->t('Original language of each page'),
        '#default_value' => $query->get('langcode', ''),
      ];
    }
    $form['withdrawn'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Withdrawn'),
      '#description' => $this->t('List pages that still use an item after its approval was withdrawn, including ArcGIS catalog items when that module is enabled. @approved items are omitted. This does not change any content.', [
        '@approved' => $this->t('Approved'),
      ]),
      '#default_value' => $query->get('withdrawn') === '1',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['apply'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filter'),
    ];
    $form['actions']['clear'] = [
      '#type' => 'link',
      '#title' => $this->t('Reset'),
      '#url' => Url::fromRoute('visualizations.placements'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $query['title'] = trim($form_state->getValue('title'));
    $query['type'] = $form_state->getValue('type');
    $query['langcode'] = $form_state->getValue('langcode');
    if ($form_state->getValue('withdrawn')) {
      $query['withdrawn'] = '1';
    }
    $form_state->setRedirect('visualizations.placements', [], ['query' => array_filter($query, static fn($value) => $value !== '' && $value !== NULL)]);
  }

}
