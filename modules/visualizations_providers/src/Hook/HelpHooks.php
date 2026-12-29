<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Module overview help for public visualization providers.
 */
final class HelpHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.visualizations_providers':
        return '<p>' . $this->t('Publish accessible charts and visitor-activated maps and reports from an approved catalog. Open <a href=":url">Public charts, maps and reports</a> under Configuration.', [
          ':url' => Url::fromRoute('visualizations_providers.settings')->toString(),
        ]) . '</p>';
    }
    return NULL;
  }

}
