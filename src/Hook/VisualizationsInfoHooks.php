<?php

declare(strict_types=1);

namespace Drupal\visualizations\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Registers the optional ArcGIS catalog in the visualization library.
 */
final class VisualizationsInfoHooks {

  /**
   * Constructs the provider discovery hook.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_visualizations_info().
   */
  #[Hook('visualizations_info')]
  public function info(): array {
    $providers = ['visualizations_media' => []];
    if (!$this->moduleHandler->moduleExists('arcgis')) {
      return $providers;
    }
    $config = $this->configFactory->get('arcgis.settings');
    $provider = [
      'settings' => 'arcgis.settings',
      'tags' => $config->getCacheTags(),
      'items' => [],
    ];
    // Derive the library from current approvals so it never needs a
    // second sync.
    foreach ($config->get('catalog') ?? [] as $id => $item) {
      $provider['items'][$id] = [
        'label' => $item['name'] . ' (' . substr($id, -6) . ')',
        'configuration' => ['portal_id' => $id],
      ];
    }
    return $providers + ['arcgis_item' => $provider];
  }

}
