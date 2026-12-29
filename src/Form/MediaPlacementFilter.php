<?php

declare(strict_types=1);

namespace Drupal\visualizations\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\media\MediaInterface;

/**
 * Selects the reusable item to trace.
 */
final class MediaPlacementFilter extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_media_placement_filter';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, array $bundles = [], ?MediaInterface $media = NULL): array {
    $withdrawn = $this->getRequest()->query->get('withdrawn') === '1';
    $form['withdrawn'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Withdrawn'),
      '#description' => $this->t('List pages that still reference Media after its catalog item was withdrawn, including ArcGIS catalog items when that module is enabled. @approved items are omitted. This does not change any content.', [
        '@approved' => $this->t('Approved'),
      ]),
      '#default_value' => $withdrawn,
    ];
    $form['item'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => 'media',
      '#selection_handler' => 'visualizations_report_media',
      '#selection_settings' => [
        'target_bundles' => $bundles,
        'withdrawn' => $withdrawn,
      ],
      '#title' => $this->t('Visualization Media'),
      '#description' => $this->t('Select a Media item to find the pages that reference it. Leave this blank with Withdrawn checked to list every visible withdrawn item.'),
      '#default_value' => $media,
      '#states' => [
        'required' => [
          ':input[name="withdrawn"]' => ['checked' => FALSE],
        ],
      ],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Find placements')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    if ($form_state->getValue('withdrawn')) {
      return;
    }
    $media = $form_state->getValue('item');
    if ($media === NULL || $media === '') {
      $form_state->setErrorByName('item', $this->t('Select a Media item to find the pages that reference it.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $query = [];
    $media = $form_state->getValue('item');
    if ($media !== NULL && $media !== '') {
      $query['media'] = $media;
    }
    if ($form_state->getValue('withdrawn')) {
      $query['withdrawn'] = '1';
    }
    $form_state->setRedirect('visualizations.media_placements', [], ['query' => $query]);
  }

}
