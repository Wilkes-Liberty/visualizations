<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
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
use Drupal\visualizations\Plugin\EntityReferenceSelection\ReportMediaSelection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Verifies the current, visible references to one visualization Media item.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class MediaPlacementsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'contextual',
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
    'visualizations_inventory_test',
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
    $this->installConfig(['filter', 'image', 'language', 'media', 'node', 'system', 'user']);
    ConfigurableLanguage::createFromLangcode('fr')->save();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    MediaType::create([
      'id' => 'visualization',
      'label' => 'Visualization',
      'source' => 'visualization',
      'source_configuration' => ['source_field' => 'field_visual'],
    ])->save();
    $this->field('media', 'visualization', 'field_visual', 'Visualization', 'visualization');
    $this->field('node', 'page', 'field_map_reference', 'Map reference', 'entity_reference', ['target_type' => 'media']);
    $this->field('node', 'page', 'field_restricted_map', 'Restricted field', 'entity_reference', ['target_type' => 'media']);
    $this->field('node', 'page', 'field_report_text', 'Report text', 'text_long');

    $anonymous = Role::load('anonymous');
    self::assertNotNull($anonymous);
    $anonymous->grantPermission('access content')->grantPermission('view media')->grantPermission('access visualization reports')->save();
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
  }

  /**
   * Finds direct and layout references, excluding private rows and revisions.
   */
  public function testDirectAndLayoutPlacements(): void {
    $media = $this->media();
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

    $this->node('Hidden field reference', ['field_restricted_map' => $media->id()]);
    $this->node('Unpublished reference', ['field_map_reference' => $media->id(), 'status' => 0]);
    $older = $this->node('Published version without reference');
    $older->setNewRevision(TRUE);
    $older->isDefaultRevision(FALSE);
    $older->setUnpublished();
    $older->set('title', 'Draft-only reference');
    $older->set('field_map_reference', $media->id());
    $older->save();

    $display = LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'page',
      'mode' => 'default',
      'status' => TRUE,
    ]);
    $display->enableLayoutBuilder()->setOverridable()->save();
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent(
      '01234567-89ab-cdef-0123-456789abcdef',
      'content',
      ['id' => 'visualizations_media', 'media_uuid' => $media->uuid()],
    ));
    $section->appendComponent(new SectionComponent(
      '01234567-89ab-cdef-0123-0123456789ab',
      'content',
      ['id' => 'visualizations_media', 'media_uuid' => $media->uuid()],
    ));
    $draft = $this->node('Unchanged published layout');
    $draft->setNewRevision(TRUE);
    $draft->isDefaultRevision(FALSE);
    $draft->set('title', 'Draft-only layout');
    $draft->set('layout_builder__layout', [['section' => $section]])->save();
    $this->node('Visible layout reference', ['layout_builder__layout' => [['section' => $section]]]);

    $withheld = $media->createDuplicate();
    $withheld->setName('Withheld visualization')->save();
    $selector = $this->container->get('plugin.manager.entity_reference_selection')->getInstance([
      'handler' => 'visualizations_report_media',
      'target_type' => 'media',
      'target_bundles' => ['visualization'],
    ]);
    self::assertInstanceOf(ReportMediaSelection::class, $selector);
    $choices = $selector->getReferenceableEntities(NULL, 'CONTAINS', 10);
    self::assertSame([$media->id() => 'River map'], $choices['visualization']);
    self::assertEquals([$media->id()], $selector->validateReferenceableEntities([$media->id(), $withheld->id()]));

    $html = $this->report($media);
    self::assertStringContainsString('Visible English reference', $html);
    self::assertStringContainsString('Visible French reference', $html);
    self::assertSame(1, substr_count($html, 'Visible layout reference'));
    self::assertStringNotContainsString('Draft-only layout', $html);
    self::assertStringNotContainsString('Unchanged published layout', $html);
    self::assertStringNotContainsString('Indexed Media', $html);
    self::assertStringContainsString('Map reference', $html);
    self::assertStringNotContainsString('Hidden field reference', $html);
    self::assertStringNotContainsString('Unpublished reference', $html);
    self::assertStringNotContainsString('Draft-only reference', $html);

    $moved = Node::load($direct->id());
    $moved->set('field_map_reference', []);
    $moved->save();
    $movedHtml = $this->report($media);
    self::assertStringNotContainsString('Visible English reference', $movedHtml);
    self::assertStringContainsString('Visible French reference', $movedHtml);
    $moved->getTranslation('fr')->set('field_map_reference', [])->save();
    self::assertStringNotContainsString('Visible French reference', $this->report($media));
    $this->node('Host after move', ['field_map_reference' => $media->id()]);
    self::assertStringContainsString('Host after move', $this->report($media));
    $deleted = $this->node('Host to delete', ['field_map_reference' => $media->id()]);
    self::assertStringContainsString('Host to delete', $this->report($media));
    $deleted->delete();
    self::assertStringNotContainsString('Host to delete', $this->report($media));

    $media->setNewRevision(TRUE);
    $media->setUnpublished()->save();
    $this->expectException(NotFoundHttpException::class);
    $this->report($media);
  }

  /**
   * Verifies a real indexed embed and ignores stale or inactive embed records.
   */
  public function testIndexedEmbeds(): void {
    if (!$this->container->get('extension.list.module')->exists('entity_usage')) {
      self::markTestSkipped('Entity Usage is not installed in this dependency set.');
    }
    $this->container->get('module_installer')->install(['entity_usage']);
    $media = $this->media();
    FilterFormat::create([
      'format' => 'report_embed',
      'name' => 'Report embed',
      'filters' => ['media_embed' => ['status' => TRUE]],
    ])->save();
    $markup = '<drupal-media data-entity-type="media" data-entity-uuid="' . $media->uuid() . '"></drupal-media>';
    $matching = $this->node('Visible indexed embed', [
      'field_report_text' => ['value' => $markup, 'format' => 'report_embed'],
    ]);
    $stale = $this->node('Stale indexed embed', [
      'field_report_text' => ['value' => 'Source changed.', 'format' => 'report_embed'],
    ]);
    $inactive = $this->node('Inactive format embed', [
      'field_report_text' => ['value' => $markup, 'format' => 'plain_text'],
    ]);

    $translated = $this->node('English without an embed');
    $translated->addTranslation('fr', [
      'title' => 'French indexed embed',
      'status' => 1,
      'field_report_text' => ['value' => $markup . $markup, 'format' => 'report_embed'],
    ]);
    $translated->save();
    $oversized = $this->node('Oversized embed', [
      'field_report_text' => ['value' => $markup . str_repeat(' ', 131072), 'format' => 'report_embed'],
    ]);
    $usage = $this->container->get('entity_usage.usage');
    $usage->registerUsage($media->id(), 'media', $translated->id(), 'node', 'fr', (int) $translated->getRevisionId(), 'media_embed', 'field_report_text');
    foreach ([$matching, $stale, $inactive, $oversized] as $node) {
      $usage->registerUsage($media->id(), 'media', $node->id(), 'node', 'en', (int) $node->getRevisionId(), 'media_embed', 'field_report_text');
    }
    self::assertStringNotContainsString('Visible indexed embed', $this->report($media));
    Role::load('anonymous')->grantPermission('access entity usage statistics')->save();
    $html = $this->report($media);
    self::assertStringContainsString('Visible indexed embed', $html);
    self::assertStringContainsString('Report text', $html);
    self::assertStringNotContainsString('Stale indexed embed', $html);
    self::assertStringNotContainsString('Inactive format embed', $html);
    self::assertStringNotContainsString('Oversized embed', $html);
    self::assertSame(1, substr_count($html, 'French indexed embed'));
    self::assertStringNotContainsString('English without an embed', $html);
    $translated->getTranslation('fr')->setUnpublished()->save();
    self::assertStringNotContainsString('French indexed embed', $this->report($media));

    // Populate the bounded window with stale rows. A valid but older row
    // outside that window must not be fetched by a follow-up scan.
    for ($id = 1000; $id < 1250; $id++) {
      $usage->registerUsage($media->id(), 'media', $id, 'node', 'en', 1, 'media_embed', 'field_report_text');
    }
    self::assertStringNotContainsString('Visible indexed embed', $this->report($media));
    $this->node('Direct after removal', ['field_map_reference' => $media->id()]);
    $this->container->get('module_installer')->uninstall(['entity_usage']);
    $html = $this->report($media);
    self::assertStringContainsString('Direct after removal', $html);
    self::assertStringNotContainsString('Indexed Media', $html);
  }

  /**
   * Follows real Paragraph relationships only through readable current fields.
   */
  public function testIndexedParagraphs(): void {
    foreach (['entity_usage', 'paragraphs', 'entity_reference_revisions'] as $module) {
      if (!$this->container->get('extension.list.module')->exists($module)) {
        self::markTestSkipped('Paragraphs and Entity Usage are required for this integration test.');
      }
    }
    $this->container->get('module_installer')->install(['paragraphs', 'entity_usage']);
    Role::load('anonymous')->grantPermission('access entity usage statistics')->save();
    $manager = $this->container->get('entity_type.manager');
    $manager->getStorage('paragraphs_type')->create(['id' => 'panel', 'label' => 'Panel'])->save();
    $this->field('node', 'page', 'field_panels', 'Page panels', 'entity_reference_revisions', ['target_type' => 'paragraph']);
    foreach (['field_map_reference', 'field_restricted_map'] as $name) {
      $this->field('paragraph', 'panel', $name, 'Panel map', 'entity_reference', ['target_type' => 'media']);
    }

    $media = $this->media();
    $panels = $manager->getStorage('paragraph');
    $panel = $panels->create(['type' => 'panel', 'field_map_reference' => $media->id()]);
    $host = $this->node('Panel on current page', ['field_panels' => ['entity' => $panel]]);
    $restricted = $panels->create(['type' => 'panel', 'field_restricted_map' => $media->id()]);
    $this->node('Restricted panel field', ['field_panels' => ['entity' => $restricted]]);
    $hidden = $panels->create(['type' => 'panel', 'status' => 0, 'field_map_reference' => $media->id()]);
    $this->node('Unpublished panel', ['field_panels' => ['entity' => $hidden]]);
    $private = $panels->create(['type' => 'panel', 'field_map_reference' => $media->id()]);
    $this->node('Unpublished panel host', ['field_panels' => ['entity' => $private], 'status' => 0]);

    $french = $panels->create(['type' => 'panel', 'langcode' => 'fr', 'field_map_reference' => $media->id()]);
    $translated = Node::create([
      'type' => 'page',
      'title' => 'Page without a panel',
      'langcode' => 'en',
      'status' => 1,
    ]);
    $translated->addTranslation('fr', [
      'title' => 'French panel page',
      'status' => 1,
      'field_panels' => ['entity' => $french],
    ]);
    $translated->save();

    $this->field('paragraph', 'panel', 'field_description', 'Panel text', 'text_long');
    FilterFormat::create([
      'format' => 'panel_embed',
      'name' => 'Panel embed',
      'filters' => ['media_embed' => ['status' => TRUE]],
    ])->save();
    $embedded = $panels->create([
      'type' => 'panel',
      'field_description' => [
        'value' => '<drupal-media data-entity-type="media" data-entity-uuid="' . $media->uuid() . '"></drupal-media>',
        'format' => 'panel_embed',
      ],
    ]);
    $this->node('Panel with embedded map', ['field_panels' => ['entity' => $embedded]]);

    $usage = $this->container->get('entity_usage.usage');
    $rows = $usage->listSources($media, FALSE, 250);
    self::assertGreaterThanOrEqual(4, count($rows));
    $html = $this->report($media);
    self::assertSame($rows, $usage->listSources($media, FALSE, 250));
    self::assertSame(1, substr_count($html, 'Panel on current page'));
    self::assertStringContainsString('Page panels', $html);
    self::assertStringContainsString('Panel with embedded map', $html);
    self::assertStringContainsString('French panel page', $html);
    self::assertStringNotContainsString('Page without a panel', $html);
    self::assertStringNotContainsString('Restricted panel field', $html);
    self::assertStringNotContainsString('Unpublished panel', $html);
    self::assertStringNotContainsString('Unpublished panel host', $html);

    Role::load('anonymous')->revokePermission('access entity usage statistics')->save();
    self::assertStringNotContainsString('Panel on current page', $this->report($media));
    Role::load('anonymous')->grantPermission('access entity usage statistics')->save();
    $host->setNewRevision(TRUE);
    $host->set('field_panels', [])->save();
    foreach ($rows as $row) {
      $usage->registerUsage($media->id(), 'media', $row['source_id'], $row['source_type'], $row['source_langcode'], (int) $row['source_vid'], $row['method'], $row['field_name']);
    }
    self::assertStringNotContainsString('Panel on current page', $this->report($media));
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
  private function media(): Media {
    $media = Media::create([
      'bundle' => 'visualization',
      'name' => 'River map',
      'status' => 1,
      'field_visual' => ['value' => 'test/river', 'alternative' => 'A river.'],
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
   * Renders the actual report as the current non-administrator.
   */
  private function report(Media $media): string {
    $request = Request::create('/admin/content/visualizations/media-placements', 'GET', ['media' => $media->id()]);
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
