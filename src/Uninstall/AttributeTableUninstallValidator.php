<?php

declare(strict_types=1);

namespace Drupal\visualizations\Uninstall;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;

/**
 * Deletes attribute tables before core's content uninstall validator runs.
 *
 * Visualizations owns unpublished visualization_attribute_table entities.
 * Core blocks uninstall while that content exists, and hook_uninstall runs
 * only after every validator has passed.
 */
final class AttributeTableUninstallValidator implements ModuleUninstallValidatorInterface {

  /**
   * Constructs the attribute table uninstall validator.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate($module): array {
    if ($module !== 'visualizations') {
      return [];
    }
    $this->deleteAttributeTables();
    return [];
  }

  /**
   * Deletes unpublished attribute tables owned by Visualizations.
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

}
