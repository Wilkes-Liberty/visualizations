<?php

namespace Drupal\visualizations\Plugin\media\Source;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Attribute\MediaSource;
use Drupal\media\MediaSourceBase;

/**
 * Allows site builders to create reusable, revisionable visualization media.
 */
#[MediaSource(
  id: 'visualization',
  label: new TranslatableMarkup('Visualization'),
  description: new TranslatableMarkup('Reuse an approved interactive item and its text alternative.'),
  allowed_field_types: ['visualization'],
)]
final class Visualization extends MediaSourceBase {

  /**
   * {@inheritdoc}
   */
  public function getMetadataAttributes(): array {
    return [];
  }

}
