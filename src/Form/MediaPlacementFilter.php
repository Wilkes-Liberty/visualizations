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
    $form['item'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => 'media',
      '#selection_handler' => 'visualizations_report_media',
      '#selection_settings' => ['target_bundles' => $bundles],
      '#title' => $this->t('Visualization Media'),
      '#description' => $this->t('Select a Media item to find the pages that reference it.'),
      '#default_value' => $media,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Find placements')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('visualizations.media_placements', [], [
      'query' => ['media' => $form_state->getValue('item')],
    ]);
  }

}
