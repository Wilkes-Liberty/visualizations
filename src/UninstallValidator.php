<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\Field\DeletedFieldsRepositoryInterface;
use Drupal\Core\Field\FieldPurger;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\media\MediaTypeInterface;

/**
 * Removes Visualization fields so core's field uninstall validator can pass.
 *
 * Uninstalling Visualizations deletes media of the Visualization source,
 * those media types, remaining Visualization field storages, and unpublished
 * attribute tables. Field data is purged in this request. Drupal otherwise
 * blocks uninstall while any Visualization field remains (DEV-2466).
 */
final class UninstallValidator implements ModuleUninstallValidatorInterface {

  use StringTranslationTrait;

  /**
   * Constructs the uninstall purge.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly DeletedFieldsRepositoryInterface $deletedFields,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate($module): array {
    if ($module !== 'visualizations') {
      return [];
    }
    $this->purgeVisualizationUsage();
    return [];
  }

  /**
   * Deletes Visualization media, types and field storages, then purges data.
   */
  private function purgeVisualizationUsage(): void {
    $types = $this->entityTypeManager->getStorage('media_type')->loadMultiple();
    foreach ($types as $type) {
      if (!$type instanceof MediaTypeInterface || $type->getSource()->getPluginId() !== 'visualization') {
        continue;
      }
      $storage = $this->entityTypeManager->getStorage('media');
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('bundle', $type->id())
        ->execute();
      if ($ids) {
        $storage->delete($storage->loadMultiple($ids));
      }
      $type->delete();
    }

    $field_storage = $this->entityTypeManager->getStorage('field_storage_config');
    $field_config = $this->entityTypeManager->getStorage('field_config');
    foreach ($field_storage->loadByProperties(['module' => 'visualizations']) as $storage) {
      $instances = $field_config->loadByProperties([
        'field_name' => $storage->getName(),
        'entity_type' => $storage->getTargetEntityTypeId(),
      ]);
      foreach ($instances as $instance) {
        $instance->delete();
      }
      if (!$storage->isDeleted()) {
        $storage->delete();
      }
    }

    $field_storage->resetCache();
    $field_config->resetCache();
    for ($i = 0; $i < 50; $i++) {
      if (!$this->deletedFields->getFieldDefinitions() && !$this->deletedFields->getFieldStorageDefinitions()) {
        break;
      }
      $this->purgeBatch();
    }
    $this->entityFieldManager->clearCachedFieldDefinitions();
    $this->deleteAttributeTables();
  }

  /**
   * Deletes unpublished attribute tables so core content checks can pass.
   */
  private function deleteAttributeTables(): void {
    if (!$this->entityTypeManager->hasDefinition('visualization_attribute_table')) {
      return;
    }
    $storage = $this->entityTypeManager->getStorage('visualization_attribute_table');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->execute();
    if ($ids) {
      $storage->delete($storage->loadMultiple($ids));
    }
  }

  /**
   * Purges one batch of deleted field data.
   */
  private function purgeBatch(): void {
    if (class_exists(FieldPurger::class) && \Drupal::hasService(FieldPurger::class)) {
      \Drupal::service(FieldPurger::class)->purgeBatch(50);
      return;
    }
    field_purge_batch(50);
  }

}
