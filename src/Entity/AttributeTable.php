<?php

declare(strict_types=1);

namespace Drupal\visualizations\Entity;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\user\EntityOwnerTrait;
use Drupal\visualizations\AttributeTableAccessControlHandler;
use Drupal\visualizations\AttributeTableListBuilder;
use Drupal\visualizations\AttributeTableViewBuilder;

/**
 * Stores selected shapefile attributes as an accessible HTML table draft.
 *
 * Drupal 10 reads only the annotation. Keep it the same as the attribute.
 *
 * @ContentEntityType(
 *   id = "visualization_attribute_table",
 *   label = @Translation("Visualization attribute table"),
 *   label_collection = @Translation("Visualization attribute tables"),
 *   label_singular = @Translation("visualization attribute table"),
 *   label_plural = @Translation("visualization attribute tables"),
 *   label_count = @PluralTranslation(
 *     singular = "@count visualization attribute table",
 *     plural = "@count visualization attribute tables",
 *   ),
 *   handlers = {
 *     "access" = "Drupal\visualizations\AttributeTableAccessControlHandler",
 *     "view_builder" = "Drupal\visualizations\AttributeTableViewBuilder",
 *     "list_builder" = "Drupal\visualizations\AttributeTableListBuilder",
 *   },
 *   admin_permission = "review visualization attribute tables",
 *   base_table = "visualization_attribute_table",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "label" = "caption",
 *     "uid" = "uid",
 *     "owner" = "uid",
 *     "published" = "status",
 *   },
 *   links = {
 *     "canonical" = "/admin/content/visualizations/attribute-tables/{visualization_attribute_table}",
 *     "collection" = "/admin/content/visualizations/attribute-tables",
 *   },
 * )
 */
#[ContentEntityType(
  id: 'visualization_attribute_table',
  label: new TranslatableMarkup('Visualization attribute table'),
  label_collection: new TranslatableMarkup('Visualization attribute tables'),
  label_singular: new TranslatableMarkup('visualization attribute table'),
  label_plural: new TranslatableMarkup('visualization attribute tables'),
  label_count: [
    'singular' => '@count visualization attribute table',
    'plural' => '@count visualization attribute tables',
  ],
  handlers: [
    'access' => AttributeTableAccessControlHandler::class,
    'view_builder' => AttributeTableViewBuilder::class,
    'list_builder' => AttributeTableListBuilder::class,
  ],
  admin_permission: 'review visualization attribute tables',
  base_table: 'visualization_attribute_table',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'caption',
    'uid' => 'uid',
    'owner' => 'uid',
    'published' => 'status',
  ],
  links: [
    'canonical' => '/admin/content/visualizations/attribute-tables/{visualization_attribute_table}',
    'collection' => '/admin/content/visualizations/attribute-tables',
  ],
)]
final class AttributeTable extends ContentEntityBase implements AttributeTableInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;
  use EntityPublishedTrait;

  /**
   * {@inheritdoc}
   */
  public function getCaption(): string {
    return (string) $this->get('caption')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getSummary(): string {
    return (string) $this->get('summary')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getColumns(): array {
    $stored = Json::decode((string) $this->get('columns')->value);
    return is_array($stored) ? $stored : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getRows(): array {
    $stored = Json::decode((string) $this->get('rows')->value);
    return is_array($stored) ? $stored : [];
  }

  /**
   * {@inheritdoc}
   */
  public function toRenderable(): array {
    $summary_id = 'visualization-attribute-table-summary-' . ($this->id() ?: 'new');
    $header = [];
    foreach ($this->getColumns() as $column) {
      $header[] = [
        'data' => ['#plain_text' => $column['name']],
        'scope' => 'col',
      ];
    }
    $rows = [];
    foreach ($this->getRows() as $record) {
      $cells = [];
      foreach ($this->getColumns() as $column) {
        $name = $column['name'];
        $cells[] = ['data' => ['#plain_text' => (string) ($record[$name] ?? '')]];
      }
      $rows[] = $cells;
    }
    return [
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['id' => $summary_id],
        'text' => ['#plain_text' => $this->getSummary()],
      ],
      'table' => [
        '#type' => 'table',
        '#caption' => ['#plain_text' => $this->getCaption()],
        '#header' => $header,
        '#rows' => $rows,
        '#empty' => ['#plain_text' => (string) new TranslatableMarkup('This attribute table has no rows.')],
        '#attributes' => [
          'aria-describedby' => $summary_id,
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);
    // Core defaults published entities to TRUE. Drafts must start unpublished.
    $published = $fields[$entity_type->getKey('published')];
    if ($published instanceof BaseFieldDefinition) {
      $published->setDefaultValue(FALSE);
    }

    $fields['caption'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Caption'))
      ->setDescription(new TranslatableMarkup('Visible title of the data table.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255);

    $fields['summary'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Summary'))
      ->setDescription(new TranslatableMarkup('Screen-reader summary of how to read the table.'))
      ->setRequired(TRUE);

    $fields['columns'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Columns'))
      ->setDescription(new TranslatableMarkup('JSON list of selected field descriptors.'))
      ->setRequired(TRUE);

    $fields['rows'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Rows'))
      ->setDescription(new TranslatableMarkup('JSON list of selected cell values.'))
      ->setRequired(TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'))
      ->setDescription(new TranslatableMarkup('The time that the table draft was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'))
      ->setDescription(new TranslatableMarkup('The time that the table was last edited.'));

    return $fields;
  }

}
