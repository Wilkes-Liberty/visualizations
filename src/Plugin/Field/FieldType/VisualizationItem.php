<?php

namespace Drupal\visualizations\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 * Stores an opaque reference and presentation preferences, never embed code.
 */
#[FieldType(
  id: 'visualization',
  label: new TranslatableMarkup('Visualization'),
  description: new TranslatableMarkup('An approved item with a text alternative.'),
  default_widget: 'visualization',
  default_formatter: 'visualization',
)]
final class VisualizationItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    $properties['value'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Library reference'))
      ->setRequired(TRUE)
      ->addConstraint('Length', ['max' => 255])
      ->addConstraint('Regex', ['pattern' => '@^[a-z0-9_:]+/[a-zA-Z0-9_.:-]+$@D']);
    $properties['alternative'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Text alternative'))
      ->setRequired(TRUE)
      // Regex skips empty strings, which optional fields can submit.
      ->addConstraint('NotBlank')
      ->addConstraint('Regex', ['pattern' => '/^(?=.*\S)[^<>]+$/sD']);
    $properties['loading'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Loading preference'))
      ->addConstraint('Choice', ['choices' => ['inherit', 'immediate', 'request']]);
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'columns' => [
        'value' => ['type' => 'varchar', 'length' => 255],
        'alternative' => ['type' => 'text', 'size' => 'big'],
        'loading' => ['type' => 'varchar', 'length' => 16],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function isEmpty(): bool {
    return $this->get('value')->getValue() === NULL || $this->get('value')->getValue() === '';
  }

}
