<?php

/**
 * @file
 * Extension points for visualization providers.
 */

/**
 * Registers one or more block plugins with the visualization library.
 *
 * Key each entry by a stable provider ID matching ^[a-z][a-z0-9_]{0,63}$.
 * By default this is the Drupal block ID. Use an empty array for a
 * placement-only block. For reusable items, supply public choices with
 * stable keys and trusted configuration. The module supplies alternative
 * and loading at render time. Providers must enforce block access and
 * return cacheable, accessible render arrays. No network requests should
 * be made during discovery.
 *
 * Compatibility policy (1.x):
 * - Keep provider IDs and item keys stable across releases. Renaming a key
 *   breaks stored fields, Media source values and Layout Builder blocks.
 * - Honor the alternative, inherit, request and immediate loading settings.
 * - Attach viewer libraries only when a local asset is present and the
 *   visitor can use the viewer. Never inject scripts, raw HTML, credentials
 *   or private file paths into render arrays or publicData().
 * - Register Drupal.behaviors with once() so repeated placements share one
 *   library download and one handler per element. On detach with trigger
 *   "unload", call once.remove() and release listeners, observers,
 *   animation frames and GPU resources. Visitors who never open a view
 *   must not download the engine. See the lifecycle test module for two
 *   local example providers.
 * - Return cache tags for approvals and cache contexts for language and
 *   permissions. Recheck access on every build.
 * - Implementing \Drupal\visualizations\DataProviderInterface is optional
 *   but required for a decoupled public-data representation. publicData()
 *   may add optional fields. Removing or retyping a documented field is a
 *   breaking change. Kind values other than chart, leaflet, maplibre,
 *   tableau and powerbi are provider-specific.
 * - Third-party providers must ship configuration schema for block settings
 *   and keep fallback markup when a library, consent or network path is
 *   unavailable.
 *
 * @return array
 *   Providers keyed by ID, with optional settings route, cache tags and items.
 */
function hook_visualizations_info(): array {
  return [
    'trail_map' => [
      'settings' => 'trails.settings',
      'tags' => ['config:trails.settings'],
      'items' => [
        'north' => [
          'label' => t('Northern trails'),
          'configuration' => ['area' => 'north'],
        ],
      ],
    ],
  ];
}

/**
 * Alters providers before discovery checks the corresponding block plugins.
 *
 * @param array $providers
 *   Provider definitions keyed by stable ID.
 */
function hook_visualizations_info_alter(array &$providers): void {
  if (isset($providers['trail_map'])) {
    $providers['trail_map']['block'] = 'custom_trail_map';
  }
}
