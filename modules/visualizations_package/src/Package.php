<?php

declare(strict_types=1);

namespace Drupal\visualizations_package;

use Drupal\models_3d\MissingResourceException;
use Drupal\arcgis\ShapefilePackage;
use Drupal\models_3d\GltfPackage;

/**
 * Dispatches a fully scanned set to exactly one installed format validator.
 */
final class Package {

  /**
   * Collects the same reviewed facts from foreground and background scans.
   */
  public static function inspect(array $entries, string $digest): array {
    return self::review($entries) + ['names' => array_keys($entries), 'digest' => $digest];
  }

  /**
   * Returns metadata and optional converted bytes for this request only.
   */
  public static function review(array $entries): array {
    $extensions = array_map(static fn(string $name) => strtolower(pathinfo($name, PATHINFO_EXTENSION)), array_keys($entries));
    $model = in_array('gltf', $extensions, TRUE);
    $required = ['shp', 'shx', 'dbf', 'prj'];
    $dataset = (bool) array_intersect($required, $extensions);
    if ($dataset && !$model && ($missing = array_diff($required, $extensions))) {
      throw new MissingComponentsException(array_map('strtoupper', $missing));
    }
    if ($model === $dataset) {
      throw new \RuntimeException('Expected one supported dataset or model.');
    }
    if ($model && class_exists(GltfPackage::class)) {
      try {
        return ['extension' => 'gltf', 'data' => GltfPackage::convert($entries)];
      }
      catch (MissingResourceException $error) {
        throw new MissingComponentsException([$error->member]);
      }
    }
    if ($dataset && class_exists(ShapefilePackage::class)) {
      return ['extension' => 'zip'] + ShapefilePackage::inspect($entries);
    }
    throw new \RuntimeException('No compatible package validator is available.');
  }

}
