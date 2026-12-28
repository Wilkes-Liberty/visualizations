<?php

declare(strict_types=1);

namespace Drupal\visualizations_package\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\visualizations_package\PackageRequirements;

/**
 * Runtime status-report checks used on Drupal 11.2 and later.
 */
final class RequirementsHooks {

  /**
   * Constructs the runtime requirements hook.
   */
  public function __construct(
    private readonly ModuleExtensionList $modules,
    private readonly string $root,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    return PackageRequirements::evaluate($this->modules->getList(), $this->root);
  }

}
