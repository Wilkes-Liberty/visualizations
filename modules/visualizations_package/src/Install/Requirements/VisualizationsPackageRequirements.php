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
    // Drupal 11.2+ require()s only this file before the module namespace is
    // registered. Load the shared evaluator directly.
    require_once dirname(__DIR__, 2) . '/PackageRequirements.php';
    return PackageRequirements::evaluate(
      \Drupal::service('extension.list.module')->getList(),
      \Drupal::root(),
    );
  }

}
