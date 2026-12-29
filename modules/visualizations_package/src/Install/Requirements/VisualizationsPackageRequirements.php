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
    return PackageRequirements::evaluate(
      \Drupal::service('extension.list.module')->getList(),
      \Drupal::root(),
    );
  }

}
