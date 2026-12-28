<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\visualizations_providers\PublicItem;

/**
 * Connects approved public items to the visualization library.
 */
final class VisualizationsInfoHooks {

  /**
   * Constructs the catalog discovery hook.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_visualizations_info().
   */
  #[Hook('visualizations_info')]
  public function info(): array {
    $config = $this->configFactory->get('visualizations_providers.settings');
    $items = [];
    foreach ((array) $config->get('items') as $id => $item) {
      if (PublicItem::approved($id, $item)) {
        $items[$id] = [
          'label' => $item['title'],
          'configuration' => ['item' => $id],
        ];
        if (($item['match_legacy'] ?? FALSE) === TRUE && in_array($item['kind'], ['tableau', 'powerbi'], TRUE)) {
          $items[$id]['content_doctor_report_sources'] = [$item['source']];
        }
      }
    }
    return [
      'public_visualization' => [
        'settings' => 'visualizations_providers.settings',
        'tags' => $config->getCacheTags(),
        'items' => $items,
      ],
    ];
  }

}
