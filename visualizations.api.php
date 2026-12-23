<?php

/**
 * @file
 * Extension points for visualization providers.
 */

/**
 * Registers one or more block plugins with the visualization library.
 *
 * Key each entry by a stable provider ID. By default this is the Drupal
 * block ID. Use an empty array for a placement-only block. For reusable
 * items, supply public choices with stable keys and trusted configuration.
 * The module supplies alternative and loading at render time. Providers
 * must enforce block access and return cacheable, accessible render arrays.
 * No network requests should be made during discovery.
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
