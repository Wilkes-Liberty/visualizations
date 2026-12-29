<?php

namespace Drupal\visualizations\Plugin\media\Source;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Attribute\MediaSource;
use Drupal\media\MediaSourceBase;
use Drupal\media\MediaTypeInterface;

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

  /**
   * {@inheritdoc}
   */
  protected function createSourceFieldStorage() {
    $storage = parent::createSourceFieldStorage();
    $storage->set('dependencies', [
      'enforced' => ['module' => ['visualizations']],
    ]);
    return $storage;
  }

  /**
   * {@inheritdoc}
   */
  public function createSourceField(MediaTypeInterface $type) {
    $field = parent::createSourceField($type);
    $field->set('dependencies', [
      'enforced' => ['module' => ['visualizations']],
    ]);
    return $field;
  }

}
