<?php

declare(strict_types=1);

namespace Drupal\visualizations_package\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Module overview help for Visualization package import.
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
    if ($route_name !== 'help.page.visualizations_package') {
      return NULL;
    }
    $output = '<p>' . $this->t('Review a private ZIP and create an unpublished Media revision.') . '</p>';
    $output .= '<p>' . $this->t('Open Content → Visualizations → Import a visualization package. Upload Guard scans the archive before Drupal stores bytes. The importer creates a moderated Media draft and does not publish.') . '</p>';
    if ($this->routeProvider->getRoutesByNames(['help.page'])) {
      $output .= '<p>' . $this->t('See <a href=":url">Visualizations</a> for the library and placements after a package is approved.', [
        ':url' => Url::fromRoute('help.page', ['name' => 'visualizations'])->toString(),
      ]) . '</p>';
    }
    return $output;
  }

}
