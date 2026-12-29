<?php

declare(strict_types=1);

namespace Drupal\visualizations_package\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Module overview help for visualization package import.
 */
final class HelpHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.visualizations_package':
        return '<p>' . $this->t('Review a private ZIP and create an unpublished Media revision. Open <a href=":url">Import a visualization package</a> under Content.', [
          ':url' => Url::fromRoute('visualizations_package.import')->toString(),
        ]) . '</p>';
    }
    return NULL;
  }

}
