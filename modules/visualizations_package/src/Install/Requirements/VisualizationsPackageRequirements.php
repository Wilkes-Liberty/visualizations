<?php

declare(strict_types=1);

namespace Drupal\visualizations_package\Install\Requirements;

use Drupal\Core\Extension\InstallRequirementsInterface;
use Drupal\visualizations_package\PackageRequirements;

/**
 * Install-time checks used on Drupal 11.2 and later.
 */
final class VisualizationsPackageRequirements implements InstallRequirementsInterface {

  /**
   * {@inheritdoc}
   */
  public static function getRequirements(): array {
    // Drupal loads this file before it can autoload the module's other classes.
    $file = dirname(__DIR__, 2) . '/PackageRequirements.php';
    if (!class_exists(PackageRequirements::class, FALSE) && is_file($file)) {
      require_once $file;
    }
    return PackageRequirements::evaluate(
      \Drupal::service('extension.list.module')->getList(),
      \Drupal::root(),
    );
  }

}
