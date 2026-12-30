<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\visualizations_providers\PublicItem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks the Withdrawn filter on the placement and Media reports.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class WithdrawnFilterTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'visualizations',
    'visualizations_providers',
    'visualizations_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Approved items are omitted; one withdrawn item on two pages lists both.
   */
  public function testPlacementWithdrawnFilter(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->config('visualizations_providers.settings')->set('items', [
      'walk' => [
        'kind' => 'chart',
        'title' => 'Distance',
        'attribution' => 'Survey team, public domain',
        'approved' => TRUE,
        'unit' => 'km',
        'rows' => [
          ['label' => 'South', 'value' => '0'],
          ['label' => 'North', 'value' => '2.45'],
        ],
      ],
      'districts' => [
        'kind' => 'leaflet',
        'title' => 'Districts',
        'attribution' => 'Public domain',
        'approved' => TRUE,
        'tiles' => '/tiles/districts',
        'latitude' => '45.6',
        'longitude' => '-120.6',
        'zoom' => 8,
      ],
    ])->save();
    $this->assertTrue(PublicItem::approved('walk', $this->config('visualizations_providers.settings')->get('items.walk')));

    $this->drupalCreateContentType(['type' => 'page']);
    LayoutBuilderEntityViewDisplay::load('node.page.default')->enableLayoutBuilder()->setOverridable()->save();
    $walk = new Section('layout_onecol');
    $walk->appendComponent(new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'public_visualization',
      'item' => 'walk',
      'alternative' => 'The north trail is longer.',
    ]));
    $map = new Section('layout_onecol');
    $map->appendComponent(new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'public_visualization',
      'item' => 'districts',
      'alternative' => 'District boundaries in the survey area.',
    ]));
    $first = $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Walk overlook',
      'status' => 1,
      'layout_builder__layout' => [['section' => $walk]],
    ]);
    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Second walk overlook',
      'status' => 1,
      'layout_builder__layout' => [['section' => $walk]],
    ]);
    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'District map',
      'status' => 1,
      'layout_builder__layout' => [['section' => $map]],
    ]);
    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Private walk',
      'status' => 0,
      'layout_builder__layout' => [['section' => $walk]],
    ]);

    $path = 'admin/content/visualizations';
    $assert = $this->assertSession();
    $this->drupalGet($path);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'access visualization reports',
    ]));
    $this->drupalGet($path);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Choose Withdrawn to list pages still using an item that is no longer approved');
    $assert->pageTextContains('including ArcGIS catalog items when that module is enabled');
    $assert->pageTextContains('The report does not change any content.');
    $assert->linkExists('Walk overlook');
    $assert->linkExists('District map');
    $assert->pageTextNotContains('Private walk');

    $this->submitForm(['withdrawn' => TRUE], 'Filter');
    $assert->pageTextContains('No visible pages currently use a withdrawn visualization');
    $assert->pageTextContains('Shared layout defaults, historical revisions');
    $assert->linkNotExists('Walk overlook');
    $assert->linkNotExists('District map');

    $this->config('visualizations_providers.settings')->set('items.walk.approved', FALSE)->save();
    $this->drupalGet($path, ['query' => ['withdrawn' => '1']]);
    $assert->linkExists('Walk overlook');
    $assert->linkExists('Second walk overlook');
    $assert->linkByHrefExists($first->toUrl()->toString());
    $assert->linkNotExists('District map');
    $assert->pageTextNotContains('Private walk');
    $this->clickLink('Walk overlook');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Walk overlook');
  }

  /**
   * Withdrawn Media on two pages lists both hosts; approved Media does not.
   */
  public function testMediaWithdrawnFilter(): void {
    $this->drupalPlaceBlock('system_main_block');
    $type = $this->createMediaType('visualization', ['id' => 'chart', 'label' => 'Chart']);
    $field = $type->getSource()->getConfiguration()['source_field'];
    $storage = FieldStorageConfig::loadByName('media', $field);
    $this->assertInstanceOf(FieldStorageConfig::class, $storage);
    $storage->setTranslatable(TRUE)->save();
    $definition = FieldConfig::loadByName('media', 'chart', $field);
    $this->assertInstanceOf(FieldConfig::class, $definition);
    $definition->setTranslatable(TRUE)->save();
    $this->drupalCreateContentType(['type' => 'page']);
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => 'field_map_reference',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'media'],
      'translatable' => TRUE,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_map_reference',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Map reference',
      'translatable' => TRUE,
    ])->save();

    $media = Media::create([
      'bundle' => 'chart',
      'name' => 'River map',
      'status' => 1,
      $field => [
        'value' => 'system_powered_by_block/sample',
        'alternative' => 'A river.',
      ],
    ]);
    $media->save();
    $first = $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Visible English reference',
      'status' => 1,
      'field_map_reference' => $media->id(),
    ]);
    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Second river page',
      'status' => 1,
      'field_map_reference' => $media->id(),
    ]);
    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Unpublished reference',
      'status' => 0,
      'field_map_reference' => $media->id(),
    ]);

    $path = 'admin/content/visualizations/media-placements';
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'view media',
      'access visualization reports',
    ]));
    $this->drupalGet($path);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('No placements are listed yet');
    $assert->pageTextContains('Choose Withdrawn to list pages still using a catalog item that is no longer approved');

    $this->submitForm(['withdrawn' => TRUE], 'Find placements');
    $assert->pageTextContains('No visible placements of a withdrawn visualization were verified');
    $assert->pageTextNotContains('Visible English reference');
    $assert->pageTextNotContains('Second river page');

    $this->container->get('keyvalue')->get('visualizations_test')->set('approved', FALSE);
    $this->drupalGet($path, ['query' => ['withdrawn' => '1']]);
    $assert->linkExists('Visible English reference');
    $assert->linkExists('Second river page');
    $assert->linkByHrefExists($first->toUrl()->toString());
    $assert->pageTextContains('Lists up to 250 withdrawn Media items you can view');
    $assert->pageTextNotContains('Unpublished reference');
    $this->clickLink('Visible English reference');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Visible English reference');
  }

}
