<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\visualizations\Uninstall\OwnedFieldUninstallValidator;

/**
 * Replaces core's field uninstall validator so owned fields can be removed.
 */
final class VisualizationsServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('field.uninstall_validator')) {
      $container->getDefinition('field.uninstall_validator')
        ->setClass(OwnedFieldUninstallValidator::class);
    }
  }

}
