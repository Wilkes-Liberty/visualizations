<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\Plugin\Field\FieldWidget\FileWidget;

/**
 * Displays the archive name without making the source package a download.
 */
#[FieldWidget(
  id: 'visualizations_app',
  label: new TranslatableMarkup('Application package'),
  field_types: ['file'],
)]
final class AppPackageWidget extends FileWidget {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getTargetEntityTypeId() === 'media'
      && $field_definition->getTargetBundle() === 'visualizations_app'
      && $field_definition->getName() === 'field_app_zip';
  }

  /**
   * {@inheritdoc}
   */
  public static function process($element, FormStateInterface $form_state, $form): array {
    $element = parent::process($element, $form_state, $form);
    foreach ($element['#files'] ?? [] as $delta => $file) {
      if (isset($element['file_' . $delta]['filename'])) {
        $element['file_' . $delta]['filename'] = [
          '#plain_text' => $file->getFilename(),
          '#weight' => -10,
        ];
      }
    }
    return $element;
  }

}
