<?php

namespace Drupal\Tests\visualizations\Functional;

use Drupal\Core\Cache\Cache;
use Drupal\field\Entity\FieldConfig;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;

/**
 * Exercises the library, report, Media workflow and approval withdrawal.
 *
 * @group visualizations
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class LibraryTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'visualizations', 'visualizations_test'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Checks report permissions and filters on real layout overrides.
   */
  public function testInventory(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalCreateContentType(['type' => 'story']);
    LayoutBuilderEntityViewDisplay::load('node.story.default')->enableLayoutBuilder()->setOverridable()->save();
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'system_powered_by_block',
    ]));
    foreach ([1, 0] as $published) {
      $this->drupalCreateNode([
        'type' => 'story',
        'title' => $published ? 'Trail guide' : 'Private itinerary',
        'status' => $published,
        'layout_builder__layout' => [['section' => $section]],
      ]);
    }
    $path = 'admin/content/visualizations';
    $assert = $this->assertSession();
    $this->drupalGet($path);
    $assert->statusCodeEquals(403);
    $this->drupalGet($path . '/library');
    $assert->statusCodeEquals(403);
    $this->drupalGet($path . '/media-placements');
    $assert->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['access content', 'access visualization reports']));
    $this->drupalGet($path . '/library');
    $assert->pageTextContains('Mountain trails');
    $assert->linkNotExists('Manage Trail maps');
    $this->clickLink('Find Trail maps placements');
    // At high zoom the results table must be reachable without a mouse.
    $assert->elementExists('css', '[role="region"][tabindex="0"][aria-label="Pages with visualizations"] table');
    $assert->pageTextContains('Enter part of a page title.');
    $assert->pageTextContains('Choose one type to narrow the list.');
    $assert->linkExists('Trail guide');
    $assert->pageTextNotContains('Private itinerary');
    $assert->linkNotExists('Edit');
    $this->submitForm(['title' => 'River'], 'Filter');
    $assert->linkNotExists('Trail guide');
    $this->clickLink('Reset');
    $assert->linkExists('Trail guide');
  }

  /**
   * Checks editor selection, rendering and the fallback on revocation.
   */
  public function testMedia(): void {
    $this->drupalPlaceBlock('system_main_block');
    $type = $this->createMediaType('visualization', ['id' => 'chart', 'label' => 'Chart']);
    $source = $type->getSource();
    $field = $source->getConfiguration()['source_field'];
    $display = $this->container->get('entity_display.repository')->getViewDisplay('media', 'chart', 'default');
    $source->prepareViewDisplay($type, $display);
    $display->save();
    $this->drupalLogin($this->drupalCreateUser(['create media', 'view media', 'access content']));
    $this->drupalGet('media/add/chart');
    $prefix = $field . '[0]';
    // Optional fields still need a description once an item is selected.
    $definition = FieldConfig::loadByName('media', 'chart', $field);
    $this->assertInstanceOf(FieldConfig::class, $definition);
    $definition->setRequired(FALSE)->save();
    $this->drupalGet('media/add/chart');
    $this->submitForm([
      'name[0][value]' => 'Summer map',
      $prefix . '[value]' => 'system_powered_by_block/sample',
    ], 'Save');
    $this->assertNull(Media::load(1));
    $this->assertSession()->elementExists('css', '[name="' . $prefix . '[alternative]"][aria-invalid="true"]');
    $this->assertSession()->elementNotExists('css', '[name="' . $prefix . '[value]"][aria-invalid="true"]');
    $this->submitForm([
      'name[0][value]' => 'Summer map',
      $prefix . '[value]' => 'system_powered_by_block/sample',
      $prefix . '[alternative]' => 'The north trail is closed.',
      $prefix . '[loading]' => 'request',
    ], 'Save');
    $media = $this->container->get('entity_type.manager')->getStorage('media')->loadUnchanged(1);
    $this->assertNotNull($media, $this->getSession()->getPage()->getText());
    $this->assertSame('request', $media->get($field)->getValue()[0]['loading']);
    $view = fn() => $this->container->get('entity_type.manager')->getViewBuilder('media')->view($media);
    $build = $view();
    $renderer = $this->container->get('renderer');
    $this->assertStringContainsString('Powered by', (string) $renderer->renderRoot($build));
    $this->container->get('keyvalue')->get('visualizations_test')->set('approved', FALSE);
    Cache::invalidateTags(['visualizations_test:catalog']);
    $build = $view();
    $this->assertStringContainsString('The north trail is closed.', (string) $renderer->renderRoot($build));
    $media->get($field)->first()->set('alternative', '<strong>Markup</strong>');
    $this->assertGreaterThan(0, $media->validate()->count());
    // Optional fields must not accept an item without its description.
    foreach (['', '  '] as $empty) {
      $media->get($field)->first()->set('alternative', $empty);
      $this->assertGreaterThan(0, $media->validate()->count());
    }
    $media->get($field)->first()->set('alternative', 'The north trail is closed.');
    $this->assertCount(0, $media->validate());
    $catalog = $this->container->get('visualizations.catalog');
    $this->assertArrayNotHasKey('viewer', $catalog->render('system_main_block/sample', 'Text', 'inherit'));
  }

  /**
   * Help remains usable without Tour, with keyboard-reachable tables.
   */
  public function testHelpWithoutTour(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('tour'));
    if ($this->container->get('extension.list.module')->exists('help_topics')) {
      $this->container->get('module_installer')->install(['help_topics']);
    }
    $this->container->get('module_installer')->install(['help']);
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'access visualization reports',
      'access administration pages',
      'access help pages',
    ]));
    $assert = $this->assertSession();
    $this->drupalGet('admin/help/visualizations');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Reuse approved visualizations');
    $this->assertNotEmpty($this->container->get('router.route_provider')->getRoutesByNames(['help.help_topic']));
    $assert->linkByHrefExists('admin/help/topic/visualizations.setup');
    $this->clickLink('Setting up a visualization library');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Connect a provider');
    $this->drupalCreateContentType(['type' => 'story']);
    LayoutBuilderEntityViewDisplay::load('node.story.default')->enableLayoutBuilder()->setOverridable()->save();
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'system_powered_by_block',
    ]));
    $this->drupalCreateNode([
      'type' => 'story',
      'title' => 'Trail guide',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);
    $this->drupalGet('admin/content/visualizations');
    $assert->elementExists('css', '[role="region"][tabindex="0"][aria-label="Pages with visualizations"] table');
    $path = $this->container->get('extension.list.module')->getPath('visualizations');
    $css = file_get_contents($this->root . '/' . $path . '/css/admin-table.css');
    $this->assertStringContainsString('max-inline-size: 100%', $css);
    $this->assertStringContainsString('overflow-x: auto', $css);
  }

  /**
   * The Visualizations tab on Content is reachable only with report access.
   */
  public function testContentLocalTask(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalPlaceBlock('local_tasks_block');
    $assert = $this->assertSession();
    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content/visualizations');
    $assert->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'access content overview',
      'access visualization reports',
    ]));
    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(200);
    $assert->linkByHrefExists('admin/content/visualizations');
    $this->clickLink('Visualizations');
    $assert->statusCodeEquals(200);
    $assert->addressEquals('admin/content/visualizations');
    $assert->linkExists('Placements');
    $assert->linkExists('Library');
    $assert->linkExists('Media placements');
  }

}
