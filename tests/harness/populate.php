<?php

/**
 * @file
 * Builds a populated visualization library, placements and French UI strings.
 *
 * Executed with `drush php:script`.
 */

declare(strict_types=1);

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\layout_builder\SectionListInterface;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\visualizations_providers\PublicItem;

if (!ConfigurableLanguage::load('fr')) {
  ConfigurableLanguage::createFromLangcode('fr')->save();
  // A first translation enables URL processors on the next container build.
  \Drupal::service('kernel')->rebuildContainer();
}

$entity = \Drupal::entityTypeManager();
$config = \Drupal::configFactory();
$uuid = \Drupal::service('uuid');
$modules = \Drupal::moduleHandler();
$config->getEditable('language.negotiation')
  ->set('url.prefixes.en', 'en')
  ->set('url.prefixes.fr', 'fr')
  ->set('url.source', 'path_prefix')
  ->save();
$config->getEditable('system.site')->set('default_langcode', 'en')->save();

$anonymous = Role::load('anonymous');
$anonymous->grantPermission('access content')
  ->grantPermission('view media')
  ->grantPermission('access visualization reports')
  ->save();

if (!NodeType::load('page')) {
  NodeType::create([
    'type' => 'page',
    'name' => 'Basic page',
  ])->save();
}
$display = LayoutBuilderEntityViewDisplay::load('node.page.default');
if (!$display) {
  $display = LayoutBuilderEntityViewDisplay::create([
    'targetEntityType' => 'node',
    'bundle' => 'page',
    'mode' => 'default',
    'status' => TRUE,
  ]);
}
$display->enableLayoutBuilder()->setOverridable()->save();
if ($modules->moduleExists('content_translation')) {
  \Drupal::service('content_translation.manager')->setEnabled('node', 'page', TRUE);
}

if (!$entity->getStorage('media_type')->load('visualization')) {
  $type = MediaType::create([
    'id' => 'visualization',
    'label' => 'Visualization',
    'source' => 'visualization',
  ]);
  $source = $type->getSource();
  $created = $source->createSourceField($type);
  $source->setConfiguration(['source_field' => $created->getName()] + $source->getConfiguration());
  $type->set('source_configuration', $source->getConfiguration());
  $type->save();
  $storage = $created->getFieldStorageDefinition();
  if (!$storage instanceof FieldStorageConfig) {
    throw new RuntimeException('The visualization source requires configurable field storage.');
  }
  $storage->save();
  $created->save();
}
$type = MediaType::load('visualization');
$source_field = $type->getSource()->getConfiguration()['source_field'];
$field = FieldConfig::loadByName('media', 'visualization', $source_field);
if (!$field instanceof FieldConfig) {
  throw new RuntimeException('The visualization source field is missing.');
}
if (!$field->isTranslatable()) {
  $field->setTranslatable(TRUE)->save();
}
if ($modules->moduleExists('content_translation')) {
  \Drupal::service('content_translation.manager')->setEnabled('media', 'visualization', TRUE);
}

$media_storage = $entity->getStorage('media');
$existing = $media_storage->loadByProperties(['bundle' => 'visualization', 'name' => 'Trail distances']);
$media = $existing ? reset($existing) : Media::create([
  'bundle' => 'visualization',
  'name' => 'Trail distances',
  'status' => 1,
  $source_field => [
    'value' => 'system_powered_by_block/sample',
    'alternative' => 'The north trail is longer.',
    'loading' => 'request',
  ],
]);
$media->save();
if (!$media->hasTranslation('fr')) {
  $media->addTranslation('fr', [
    'name' => 'Distances des sentiers',
    'status' => 1,
    $source_field => [
      'value' => 'system_powered_by_block/sample',
      'alternative' => 'Le sentier nord est plus long.',
      'loading' => 'request',
    ],
  ])->save();
}

$chart = [
  'kind' => 'chart',
  'title' => 'Distance',
  'attribution' => 'Survey team, public domain',
  'approved' => TRUE,
  'unit' => 'km',
  'rows' => [
    ['label' => 'South', 'value' => '0'],
    ['label' => 'North', 'value' => '2.45'],
  ],
];
$map = [
  'kind' => 'leaflet',
  'title' => 'Districts',
  'attribution' => 'Public domain',
  'approved' => TRUE,
  'source_url' => 'https://example.org/districts',
  'tiles' => '/tiles/districts',
  'latitude' => '45.6',
  'longitude' => '-120.6',
  'zoom' => 8,
];
$globe = ['kind' => 'maplibre'] + $map;
$globe['title'] = 'Districts GL';
$report = [
  'kind' => 'tableau',
  'title' => 'Public report',
  'attribution' => 'Survey',
  'approved' => TRUE,
  'source' => 'https://public.tableau.com/views/Workbook/View',
];

if ($modules->moduleExists('visualizations_providers') && class_exists(PublicItem::class)) {
  $settings = $config->getEditable('visualizations_providers.settings');
  $settings->set('items.walk', $chart)
    ->set('items.districts', $map)
    ->set('items.globe', $globe)
    ->set('items.report', $report)
    ->save();
  if (!PublicItem::approved('walk', $chart) || !PublicItem::approved('districts', $map)) {
    throw new RuntimeException('Lab fixtures failed public item validation.');
  }
}

$place = static function (string $title, array $components, string $langcode = 'en') use ($uuid): Node {
  $section = new Section('layout_onecol');
  foreach ($components as $component) {
    $section->appendComponent(new SectionComponent($uuid->generate(), 'content', $component));
  }
  $values = [
    'type' => 'page',
    'title' => $title,
    'langcode' => $langcode,
    'status' => 1,
    'path' => ['alias' => '/' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title))],
    'layout_builder__layout' => [['section' => $section]],
  ];
  $existing = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties([
    'title' => $title,
    'type' => 'page',
  ]);
  if ($existing) {
    $node = reset($existing);
    $node->set('layout_builder__layout', [['section' => $section]]);
    $node->save();
    return $node;
  }
  $node = Node::create($values);
  $node->save();
  return $node;
};

$routes = [];
if ($modules->moduleExists('visualizations_lifecycle_test')) {
  $routes['replacements'] = \Drupal::urlGenerator()->generateFromRoute('visualizations_lifecycle_test.ajax');
}
$routes['trail'] = $place('Trail guide', [
  ['id' => 'system_powered_by_block'],
])->toUrl()->toString();
if ($modules->moduleExists('visualizations_providers')) {
  $routes['chart'] = $place('Chart page', [
    [
      'id' => 'public_visualization',
      'item' => 'walk',
      'alternative' => 'The north trail is longer.',
    ],
  ])->toUrl()->toString();
  $routes['leaflet'] = $place('Leaflet page', [
    [
      'id' => 'public_visualization',
      'item' => 'districts',
      'alternative' => 'District boundaries in the survey area.',
    ],
  ])->toUrl()->toString();
  $repeat = [
    'id' => 'public_visualization',
    'item' => 'districts',
    'alternative' => 'District boundaries in the survey area.',
  ];
  $routes['repeated'] = $place('Repeated map', [$repeat, $repeat])->toUrl()->toString();
  $routes['maplibre'] = $place('MapLibre page', [
    [
      'id' => 'public_visualization',
      'item' => 'globe',
      'alternative' => 'District boundaries in the survey area.',
    ],
  ])->toUrl()->toString();
  $routes['report'] = $place('Report page', [
    [
      'id' => 'public_visualization',
      'item' => 'report',
      'alternative' => 'A public summary of the same distances.',
    ],
  ])->toUrl()->toString();
  $mixed = $place('Mixed maps', [
    [
      'id' => 'public_visualization',
      'item' => 'districts',
      'alternative' => 'Raster districts.',
    ],
    [
      'id' => 'public_visualization',
      'item' => 'globe',
      'alternative' => 'Vector districts.',
    ],
  ]);
  $routes['mixed'] = $mixed->toUrl()->toString();
  if (!$mixed->hasTranslation('fr')) {
    $layout = $mixed->get('layout_builder__layout');
    if (!$layout instanceof SectionListInterface) {
      throw new RuntimeException('The translated page requires a layout.');
    }
    $section = $layout->getSection(0);
    $mixed->addTranslation('fr', [
      'title' => 'Cartes mixtes',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ])->save();
  }
  $routes['mixed_fr'] = $mixed->toUrl('canonical', ['language' => ConfigurableLanguage::load('fr')])->toString();
  if (!str_starts_with($routes['mixed_fr'], '/fr/')) {
    throw new RuntimeException('The French fixture URL must use the configured language prefix.');
  }
}
file_put_contents(\Drupal::root() . '/sites/default/files/playwright-routes.json', json_encode($routes, JSON_PRETTY_PRINT) . "\n");

if (\Drupal::hasService('locale.storage')) {
  $storage = \Drupal::service('locale.storage');
  $strings = [
    'Category' => 'Catégorie',
    'Value' => 'Valeur',
    'Source' => 'Source',
    'Open interactive map' => 'Ouvrir la carte interactive',
    'Close interactive view' => 'Fermer la vue interactive',
    'The interactive map is unavailable.' => "La carte interactive n'est pas disponible.",
    'The view is unavailable. Please use the text alternative.' => "La vue n'est pas disponible. Utilisez le texte de remplacement.",
    'Open external report' => 'Ouvrir le rapport externe',
    'Loading map…' => 'Chargement de la carte…',
  ];
  foreach ($strings as $source => $translation) {
    $string = $storage->findString(['source' => $source]);
    if (!$string) {
      $string = $storage->createString(['source' => $source])->save();
    }
    $existing = $storage->findTranslation(['lid' => $string->lid, 'language' => 'fr']);
    if ($existing && !$existing->isNew()) {
      $existing->setString($translation)->save();
      continue;
    }
    $storage->createTranslation([
      'lid' => $string->lid,
      'language' => 'fr',
      'translation' => $translation,
    ])->save();
  }
}

\Drupal::service('cache_tags.invalidator')->invalidateTags(['config:visualizations_providers.settings']);
drupal_flush_all_caches();
print "Populated visualization placements.\n";
