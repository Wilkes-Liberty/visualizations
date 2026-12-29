<?php

declare(strict_types=1);

namespace Drupal\visualizations_package;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Shared install and runtime checks for package inspection.
 */
final class PackageRequirements {

  /**
   * Builds requirement rows for install and the status report.
   *
   * @param array<string, \Drupal\Core\Extension\Extension> $modules
   *   Installed and discovered extensions keyed by machine name.
   * @param string $root
   *   Drupal application root.
   *
   * @return array<string, array<string, mixed>>
   *   Requirement rows keyed by a stable identifier.
   */
  public static function evaluate(array $modules, string $root): array {
    $requirements = [];
    // Before Drupal 11.2 the enum does not exist. Its value for an error is 2.
    $error = enum_exists(RequirementSeverity::class) ? RequirementSeverity::Error : 2;
    // The dependency may be discovered but not yet enabled during installation.
    if (!isset($modules['upload_guard']) || !is_file($root . '/' . $modules['upload_guard']->getPath() . '/src/PackageInspector.php')) {
      $requirements['visualizations_package_guard'] = [
        'title' => new TranslatableMarkup('Package inspection'),
        'value' => new TranslatableMarkup('Install a version of Upload Guard that supports package inspection.'),
        'severity' => $error,
      ];
    }
    if (!class_exists(\ZipArchive::class)) {
      $requirements['visualizations_package_zip'] = [
        'title' => new TranslatableMarkup('ZIP support'),
        'value' => new TranslatableMarkup('Enable the PHP ZIP extension.'),
        'severity' => $error,
      ];
    }
    return $requirements;
  }

}
