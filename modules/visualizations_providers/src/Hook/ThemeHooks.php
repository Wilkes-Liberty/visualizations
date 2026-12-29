<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme definitions for public visualizations.
 */
final class ThemeHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'public_visualization' => [
        'variables' => [
          'item' => NULL,
          'alternative' => NULL,
          'maximum' => NULL,
          'available' => FALSE,
        ],
      ],
    ];
  }

}
