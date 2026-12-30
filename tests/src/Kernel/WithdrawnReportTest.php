<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\visualizations\Controller\MediaPlacements;
use Drupal\visualizations\Controller\Placements;
use Drupal\visualizations_providers\PublicItem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Filters placement and Media reports to withdrawn catalog items.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class WithdrawnReportTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'field',
    'file',
    'filter',
    'image',
    'language',
    'layout_builder',
    'layout_discovery',
    'media',
    'node',
    'system',
    'text',
    'user',
    'visualizations',
    'visualizations_contract_test',
    'visualizations_inventory_test',
    'visualizations_providers',
    'visualizations_test',
  ];

  /**
   * A public chart used as the withdrawn catalog item.
   */
  private const CHART = [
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

  /**
   * A still-approved map that must not appear under Withdrawn.
   */
  private const MAP = [
    'kind' => 'leaflet',
    'title' => 'Districts',
    'attribution' => 'Public domain',
    'approved' => TRUE,
    'tiles' => '/tiles/districts',
    'latitude' => '45.6',
    'longitude' => '-120.6',
    'zoom' => 8,
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig([
      'filter',
      'image',
      'language',
      'media',
      'node',
      'system',
      'user',
      'visualizations_providers',
    ]);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $display = LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'page',
      'mode' => 'default',
      'status' => TRUE,
    ]);
    $display->enableLayoutBuilder()->setOverridable()->save();
    MediaType::create([
      'id' => 'visualization',
      'label' => 'Visualization',
      'source' => 'visualization',
      'source_configuration' => ['source_field' => 'field_visual'],
    ])->save();
    $this->field('media', 'visualization', 'field_visual', 'Visualization', 'visualization');
    $this->field('node', 'page', 'field_map_reference', 'Map reference', 'entity_reference', ['target_type' => 'media']);
    $this->field('node', 'page', 'field_restricted_map', 'Restricted field', 'entity_reference', ['target_type' => 'media']);
    $this->config('visualizations_providers.settings')->set('items', [
      'walk' => self::CHART,
      'districts' => self::MAP,
    ])->save();
    $this->assertTrue(PublicItem::approved('walk', self::CHART));

    $anonymous = Role::load('anonymous');
    self::assertNotNull($anonymous);
    $anonymous->grantPermission('access content')
      ->grantPermission('view media')
      ->grantPermission('access visualization reports')
      ->save();
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
  }

  /**
   * Approved layout items stay off the Withdrawn list, including private rows.
   */
  public function testApprovedLayoutItemsAreOmitted(): void {
    $this->layoutNode('Walk overlook', 'walk');
    $this->layoutNode('Second walk overlook', 'walk');
    $this->layoutNode('District map', 'districts');
    $this->layoutNode('Private walk', 'walk', 0);

    $withdrawn = $this->placementReport(['withdrawn' => '1']);
    $this->assertStringContainsString('No visible pages currently use a withdrawn visualization', $withdrawn);
    $this->assertStringContainsString('Shared layout defaults, historical revisions', $withdrawn);
    $this->assertStringNotContainsString('Walk overlook', $withdrawn);
    $this->assertStringNotContainsString('Second walk overlook', $withdrawn);
    $this->assertStringNotContainsString('District map', $withdrawn);
    $this->assertStringNotContainsString('Private walk', $withdrawn);
  }

  /**
   * One withdrawn item placed on two pages lists both visible hosts.
   */
  public function testWithdrawnLayoutItemOnTwoPages(): void {
    $first = $this->layoutNode('Walk overlook', 'walk');
    $this->layoutNode('Second walk overlook', 'walk');
    $this->layoutNode('District map', 'districts');
    $this->layoutNode('Private walk', 'walk', 0);
    $this->portalNode('ArcGIS style districts', 'districts');

    $this->config('visualizations_providers.settings')
      ->set('items.walk.approved', FALSE)
      ->save();
    $this->container->get('state')->set('visualizations_contract_test.withdrawn', ['districts']);

    $default = $this->placementReport();
    $this->assertStringContainsString('Walk overlook', $default);
    $this->assertStringContainsString('District map', $default);

    $withdrawn = $this->placementReport(['withdrawn' => '1']);
    $this->assertStringContainsString('Walk overlook', $withdrawn);
    $this->assertStringContainsString('Second walk overlook', $withdrawn);
    $this->assertStringContainsString('/node/' . $first->id(), $withdrawn);
    $this->assertStringContainsString('ArcGIS style districts', $withdrawn);
    $this->assertStringNotContainsString('District map', $withdrawn);
    $this->assertStringNotContainsString('Private walk', $withdrawn);
    $this->assertSame(1, substr_count($withdrawn, 'Walk overlook'));
  }

  /**
   * Language filtering still groups the withdrawn layout by translation.
   */
  public function testWithdrawnLayoutKeepsTranslationFilter(): void {
    $section = $this->section('walk');
    $node = Node::create([
      'type' => 'page',
      'title' => 'Walk overlook',
      'langcode' => 'en',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);
    $node->addTranslation('fr', [
      'title' => 'Guide des sentiers',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);
    $node->save();
    $this->config('visualizations_providers.settings')
      ->set('items.walk.approved', FALSE)
      ->save();

    $english = $this->placementReport(['withdrawn' => '1']);
    $this->assertStringContainsString('Walk overlook', $english);
    $this->assertStringNotContainsString('Guide des sentiers', $english);

    $french = $this->placementReport(['withdrawn' => '1', 'langcode' => 'fr']);
    $this->assertStringContainsString('Guide des sentiers', $french);
    $this->assertStringNotContainsString('Walk overlook', $french);
  }

  /**
   * Approved Media stays off Withdrawn; inaccessible hosts stay omitted.
   */
  public function testApprovedMediaIsOmittedFromWithdrawnFilter(): void {
    $media = $this->media('River map');
    $this->node('Visible English reference', ['field_map_reference' => $media->id()]);
    $this->node('Second river page', ['field_map_reference' => $media->id()]);
    $this->node('Hidden field reference', ['field_restricted_map' => $media->id()]);
    $this->node('Unpublished reference', [
      'field_map_reference' => $media->id(),
      'status' => 0,
    ]);
    $withheld = $this->media('Withheld visualization');
    $this->node('Withheld host', ['field_map_reference' => $withheld->id()]);

    $html = $this->mediaReport(['withdrawn' => '1']);
    $this->assertStringContainsString('No visible placements of a withdrawn visualization were verified', $html);
    $this->assertStringNotContainsString('Visible English reference', $html);
    $this->assertStringNotContainsString('Second river page', $html);
    $this->assertStringNotContainsString('Hidden field reference', $html);
    $this->assertStringNotContainsString('Unpublished reference', $html);
    $this->assertStringNotContainsString('Withheld host', $html);

    $selected = $this->mediaReport(['withdrawn' => '1', 'media' => $media->id()]);
    $this->assertStringNotContainsString('Visible English reference', $selected);
  }

  /**
   * One withdrawn Media item placed on two pages lists both translations.
   */
  public function testWithdrawnMediaOnTwoPages(): void {
    $media = $this->media('River map');
    $direct = Node::create([
      'type' => 'page',
      'title' => 'Visible English reference',
      'langcode' => 'en',
      'status' => 1,
      'field_map_reference' => $media->id(),
    ]);
    $direct->addTranslation('fr', [
      'title' => 'Visible French reference',
      'status' => 1,
      'field_map_reference' => $media->id(),
    ]);
    $direct->save();
    $this->node('Second river page', ['field_map_reference' => $media->id()]);
    $this->node('Hidden field reference', ['field_restricted_map' => $media->id()]);
    $this->node('Unpublished reference', [
      'field_map_reference' => $media->id(),
      'status' => 0,
    ]);
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent(
      '01234567-89ab-cdef-0123-456789abcdef',
      'content',
      ['id' => 'visualizations_media', 'media_uuid' => $media->uuid()],
    ));
    $this->node('Visible layout reference', ['layout_builder__layout' => [['section' => $section]]]);

    $this->container->get('keyvalue')->get('visualizations_test')->set('approved', FALSE);

    $html = $this->mediaReport(['withdrawn' => '1']);
    $this->assertStringContainsString('Visible English reference', $html);
    $this->assertStringContainsString('Visible French reference', $html);
    $this->assertStringContainsString('Second river page', $html);
    $this->assertSame(1, substr_count($html, 'Visible layout reference'));
    $this->assertStringContainsString('/node/' . $direct->id(), $html);
    $this->assertStringContainsString('Lists up to 250 withdrawn Media items you can view', $html);
    $this->assertStringNotContainsString('Hidden field reference', $html);
    $this->assertStringNotContainsString('Unpublished reference', $html);

    $narrow = $this->mediaReport(['withdrawn' => '1', 'media' => $media->id()]);
    $this->assertStringContainsString('Visible English reference', $narrow);
    $this->assertStringContainsString('Second river page', $narrow);
  }

  /**
   * Creates one translatable test field.
   */
  private function field(string $entityType, string $bundle, string $name, string $label, string $type, array $settings = []): void {
    $storage = FieldStorageConfig::create([
      'entity_type' => $entityType,
      'field_name' => $name,
      'type' => $type,
      'settings' => $settings,
      'translatable' => TRUE,
    ]);
    $storage->save();
    FieldConfig::create([
      'field_storage' => $storage,
      'bundle' => $bundle,
      'label' => $label,
      'translatable' => TRUE,
    ])->save();
  }

  /**
   * Creates an approved-to-view synthetic Media record.
   */
  private function media(string $name): Media {
    $media = Media::create([
      'bundle' => 'visualization',
      'name' => $name,
      'status' => 1,
      'field_visual' => ['value' => 'system_powered_by_block/sample', 'alternative' => 'A river.'],
    ]);
    $media->save();
    return $media;
  }

  /**
   * Saves one synthetic page whose placements can be checked.
   */
  private function node(string $title, array $values = []): Node {
    $node = Node::create($values + ['type' => 'page', 'title' => $title, 'status' => 1]);
    $node->save();
    return $node;
  }

  /**
   * Places an approved public visualization in a layout override.
   */
  private function layoutNode(string $title, string $item, int $status = 1): Node {
    return $this->node($title, [
      'status' => $status,
      'layout_builder__layout' => [['section' => $this->section($item)]],
    ]);
  }

  /**
   * Places a provider block using portal_id, matching ArcGIS catalog items.
   */
  private function portalNode(string $title, string $item): Node {
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent(
      $this->container->get('uuid')->generate(),
      'content',
      [
        'id' => 'contract_visualization',
        'portal_id' => $item,
        'alternative' => 'District boundaries.',
      ],
    ));
    return $this->node($title, ['layout_builder__layout' => [['section' => $section]]]);
  }

  /**
   * Builds a one-column layout for a public visualization item.
   */
  private function section(string $item): Section {
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent(
      $this->container->get('uuid')->generate(),
      'content',
      [
        'id' => 'public_visualization',
        'item' => $item,
        'alternative' => 'The north trail is longer.',
      ],
    ));
    return $section;
  }

  /**
   * Renders the layout inventory for the current anonymous reporter.
   */
  private function placementReport(array $query = []): string {
    $request = Request::create('/admin/content/visualizations', 'GET', $query);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $stack = $this->container->get('request_stack');
    $stack->push($request);
    try {
      $build = Placements::create($this->container)->build($request);
      return (string) $this->container->get('renderer')->renderInIsolation($build);
    }
    finally {
      $stack->pop();
    }
  }

  /**
   * Renders the Media report for the current anonymous reporter.
   */
  private function mediaReport(array $query = []): string {
    $request = Request::create('/admin/content/visualizations/media-placements', 'GET', $query);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $stack = $this->container->get('request_stack');
    $stack->push($request);
    try {
      $build = MediaPlacements::create($this->container)->build($request);
      return (string) $this->container->get('renderer')->renderInIsolation($build);
    }
    finally {
      $stack->pop();
    }
  }

}
