<?php

declare(strict_types=1);

namespace Drupal\visualizations\Uninstall;

use Drupal\field\FieldUninstallValidator;

/**
 * Lets Visualizations uninstall while it still owns visualization fields.
 *
 * Core's field uninstall validator blocks any module that provides a field
 * type still in use. Visualization source fields are created for this module
 * and removed in hook_uninstall, so they must not prevent removal.
 */
final class OwnedFieldUninstallValidator extends FieldUninstallValidator {

  /**
   * {@inheritdoc}
   */
  protected function getFieldStoragesByModule($module) {
    if ($module === 'visualizations') {
      return [];
    }
    return parent::getFieldStoragesByModule($module);
  }

}
