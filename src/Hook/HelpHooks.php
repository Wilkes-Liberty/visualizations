<?php

declare(strict_types=1);

namespace Drupal\visualizations\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Module overview help for Visualizations.
 */
final class HelpHooks {

  use StringTranslationTrait;

  /**
   * Constructs the help hook.
   */
  public function __construct(
    private readonly RouteProviderInterface $routeProvider,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.visualizations':
        $output = '<p>' . $this->t('Reuse approved visualizations in Media and find blocks placed with Layout Builder.') . '</p>';
        if ($this->routeProvider->getRoutesByNames(['help.help_topic'])) {
          $output .= '<p>' . $this->t('Follow <a href=":url">Setting up a visualization library</a> to connect a provider, reuse items and check placements.', [
            ':url' => Url::fromRoute('help.help_topic', ['id' => 'visualizations.setup'])->toString(),
          ]) . '</p>';
        }
        else {
          $output .= '<p>' . $this->t('Enable a compatible provider and approve an item. Open the Visualizations report under Content to browse the library and find placements.') . '</p>';
        }
        return $output;
    }
    return NULL;
  }

}
