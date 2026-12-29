<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Module overview help for Visualizations Providers.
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
    if ($route_name !== 'help.page.visualizations_providers') {
      return NULL;
    }
    $output = '<p>' . $this->t('Publish accessible charts and visitor-activated maps and reports from an approved catalog.') . '</p>';
    $output .= '<p>' . $this->t('Open Configuration → Media → Visualizations Providers to add a public item, review it and approve it for Media and Layout Builder. Visitors never receive embed code from this form.') . '</p>';
    if ($this->routeProvider->getRoutesByNames(['help.page'])) {
      $output .= '<p>' . $this->t('See <a href=":url">Visualizations</a> for the library, placements and Media field.', [
        ':url' => Url::fromRoute('help.page', ['name' => 'visualizations'])->toString(),
      ]) . '</p>';
    }
    return $output;
  }

}
