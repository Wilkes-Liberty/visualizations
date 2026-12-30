<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\ConfigurableLanguageManagerInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\language\LanguageNegotiatorInterface;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionListInterface;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\media\Kernel\MediaKernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\visualizations\Catalog;
use Drupal\visualizations\Plugin\Block\VisualizationMediaBlock;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Reuses one moderated, translated visualization in two saved layouts.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class MediaReuseTest extends MediaKernelTestBase {

  use ContentModerationTestTrait;
  use SchemaCheckTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'visualizations',
    'visualizations_test',
    'block',
    'content_moderation',
    'workflows',
    'node',
    'text',
    'filter',
    'language',
    'layout_builder',
    'layout_discovery',
  ];

  /**
   * Exercises the real form and persists its settings on a single page.
   */
  private function place(Media $media, string $loading): SectionComponent {
    $plugin = $this->container->get('plugin.manager.block')->createInstance('visualizations_media');
    $state = (new FormState())->setValue('media', $media->id())->setValue('loading', $loading);
    $form = $plugin->blockForm([], $state);
    $this->assertSame(['chart'], $form['media']['#selection_settings']['target_bundles']);
    $plugin->blockValidate($form, $state);
    $this->assertSame([], $state->getErrors());
    $plugin->blockSubmit($form, $state);
    $settings = $plugin->getConfiguration();
    $this->assertConfigSchema($this->container->get('config.typed'), 'block.settings.visualizations_media', $settings);
    $this->assertSame($media->uuid(), $settings['media_uuid']);
    $this->assertArrayNotHasKey('alternative', $settings);
    $section = new Section('layout_onecol');
    $uuid = $this->container->get('uuid')->generate();
    $section->appendComponent(new SectionComponent($uuid, 'content', $settings));
    $node = Node::create([
      'type' => 'story',
      'title' => $loading,
      'layout_builder__layout' => [['section' => $section]],
    ]);
    $node->save();
    $saved = $this->container->get('entity_type.manager')->getStorage('node')->loadUnchanged($node->id());
    $layout = $saved->get('layout_builder__layout');
    $this->assertInstanceOf(SectionListInterface::class, $layout);
    return $layout->getSection(0)->getComponent($uuid);
  }

  /**
   * Renders a complete placement and captures its bubbled cache metadata.
   */
  private function renderPlacement(SectionComponent $component, bool $preview = FALSE): array {
    $build = ['placement' => $component->toRenderArray([], $preview)];
    if (!$preview) {
      // Cache the parent as a host page would, without any manual cache tags.
      $build['#cache']['keys'] = ['reuse_test', $component->getUuid()];
    }
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    return [$html, $build['#cache']];
  }

  /**
   * Verifies translated publication, revocation and placement-only choices.
   */
  public function testReuse(): void {
    $this->installEntitySchema('content_moderation_state');
    $this->installEntitySchema('node');
    $this->installSchema('node', 'node_access');
    $this->installConfig(['node', 'language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    NodeType::create(['type' => 'story', 'name' => 'Story'])->save();
    $display = $this->container->get('entity_display.repository')->getViewDisplay('node', 'story');
    $this->assertInstanceOf(LayoutBuilderEntityViewDisplay::class, $display);
    $display->enableLayoutBuilder()->setOverridable()->save();

    $type = $this->createMediaType('visualization', ['id' => 'chart']);
    $name = $type->getSource()->getConfiguration()['source_field'];
    $field = FieldConfig::loadByName('media', 'chart', $name);
    $this->assertInstanceOf(FieldConfig::class, $field);
    $field->setTranslatable(TRUE)->save();
    $this->addEntityTypeAndBundleToWorkflow($this->createEditorialWorkflow(), 'media', 'chart');
    $media = Media::create([
      'bundle' => 'chart',
      'name' => 'Closures',
      'langcode' => 'en',
      'moderation_state' => 'published',
      $name => [
        'value' => 'system_powered_by_block/sample',
        'alternative' => 'North trail closed.',
        'loading' => 'immediate',
      ],
    ]);
    $media->save();
    $media->addTranslation('fr', [
      'name' => 'Fermetures',
      'moderation_state' => 'published',
      $name => [
        'value' => 'system_powered_by_block/sample',
        'alternative' => 'Sentier nord fermé.',
        'loading' => 'request',
      ],
    ])->save();
    $media = Media::load($media->id());
    // Observe the final provider settings without replacing the real block.
    $manager = $this->container->get('plugin.manager.block');
    $spy = $this->createMock(BlockManagerInterface::class);
    $spy->method('getDefinition')->willReturnCallback($manager->getDefinition(...));
    $loads = [];
    $spy->method('createInstance')->willReturnCallback(static function ($id, $settings) use ($manager, &$loads) {
      $loads[] = $settings['loading'];
      return $manager->createInstance($id, $settings);
    });
    $catalog = new Catalog($this->container->get('module_handler'), $spy, $this->container->get('current_user'));
    $this->container->set('visualizations.catalog', $catalog);
    $first = $this->place($media, 'media');
    $second = $this->place($media, 'request');
    $firstBlock = $first->getPlugin();
    $secondBlock = $second->getPlugin();
    $this->assertInstanceOf(VisualizationMediaBlock::class, $firstBlock);
    $this->assertInstanceOf(VisualizationMediaBlock::class, $secondBlock);
    $this->assertContains($media->getConfigDependencyName(), $firstBlock->calculateDependencies()['content']);
    $this->assertSame('media', $firstBlock->getConfiguration()['loading']);
    $this->assertSame('request', $secondBlock->getConfiguration()['loading']);
    $this->assertSame('immediate', $media->get($name)->getValue()[0]['loading']);

    // Saving a pending edit must not change either published placement.
    $media->setNewRevision(TRUE);
    $media->get($name)->first()->set('alternative', 'Private revision');
    $media->set('moderation_state', 'draft');
    $media->save();
    $role = Role::create(['id' => 'visitor', 'label' => 'Visitor']);
    $role->grantPermission('view media')->save();
    $visitor = User::create(['name' => 'visitor', 'status' => 1, 'roles' => ['visitor']]);
    $visitor->save();
    $account = $this->container->get('current_user');
    $account->setAccount($visitor);
    foreach ([$first, $second] as $component) {
      [$html, $cache] = $this->renderPlacement($component);
      $this->assertStringContainsString('Powered by', $html);
      $this->assertContains('media:' . $media->id(), $cache['tags']);
      $this->assertContains('visualizations_test:catalog', $cache['tags']);
      $this->assertContains('languages:language_content', $cache['contexts']);
      $this->assertContains('user.permissions', $cache['contexts']);
      [$preview] = $this->renderPlacement($component, TRUE);
      $this->assertStringContainsString('North trail closed.', $preview);
      $this->assertStringNotContainsString('Powered by', $preview);
    }

    $initialLoads = $loads;
    $this->assertSame(['immediate', 'request'], $initialLoads);
    $keys['#cache'] = [
      'keys' => ['reuse_test', $first->getUuid()],
      'contexts' => $this->container->getParameter('renderer.config')['required_cache_contexts'],
    ];
    $this->assertNotFalse($this->container->get('render_cache')->get($keys));
    $this->container->get('keyvalue')->get('visualizations_test')->set('approved', FALSE);
    Cache::invalidateTags(['visualizations_test:catalog']);
    $this->assertFalse($this->container->get('render_cache')->get($keys));
    $languages = $this->container->get('language_manager');
    $this->assertInstanceOf(ConfigurableLanguageManagerInterface::class, $languages);
    foreach (['en' => 'North trail closed.', 'fr' => 'Sentier nord fermé.'] as $langcode => $text) {
      $negotiator = $this->createMock(LanguageNegotiatorInterface::class);
      $negotiator->method('initializeType')->willReturn(['test' => ConfigurableLanguage::load($langcode)]);
      $languages->setNegotiator($negotiator);
      $translation = Media::load($media->id())->getTranslation($langcode);
      $formatted = $translation->get($name)->view(['type' => 'visualization', 'label' => 'hidden']);
      $this->assertStringContainsString($text, (string) $this->container->get('renderer')->renderRoot($formatted));
      $this->assertContains('visualizations_test:catalog', $formatted['#cache']['tags']);
      foreach ([$first, $second] as $component) {
        [$html, $cache] = $this->renderPlacement($component);
        $this->assertStringContainsString($text, $html);
        $this->assertStringNotContainsString('Private revision', $html);
        $this->assertStringNotContainsString('Powered by', $html);
        $this->assertContains('visualizations_test:catalog', $cache['tags']);
      }
    }
    $this->container->get('keyvalue')->get('visualizations_test')->set('approved', TRUE);
    Cache::invalidateTags(['visualizations_test:catalog']);
    $this->assertStringContainsString('Powered by', $this->renderPlacement($first)[0]);
    $this->assertSame(['immediate', 'request', 'request'], $loads);
    $denied = User::create(['name' => 'restricted', 'status' => 1]);
    $denied->save();
    $account->setAccount($denied);
    $this->assertFalse($firstBlock->access($denied));
    $this->assertSame('', trim($this->renderPlacement($first)[0]));
    $this->assertStringNotContainsString('Sentier nord fermé.', $this->renderPlacement($second, TRUE)[0]);
    $account->setAccount($this->user);
    // Archive the French translation and verify cache invalidation even for
    // accounts allowed to inspect unpublished Media.
    $published = Media::load($media->id())->getTranslation('fr');
    $published->setNewRevision(TRUE);
    $published->set('moderation_state', 'archived');
    $published->save();
    $this->assertFalse($firstBlock->access($this->user));
    $account->setAccount($visitor);
    $this->assertSame('', trim($this->renderPlacement($first)[0]));
    $account->setAccount($this->user);
    $media->delete();
    $this->assertFalse($firstBlock->access($this->user));
    $this->assertContains('media_list', $secondBlock->build()['#cache']['tags']);
  }

  /**
   * Reuses one Media item on a second host type through the field plugins.
   */
  public function testFieldHostAndPendingTranslation(): void {
    $this->installEntitySchema('content_moderation_state');
    $this->installEntitySchema('node');
    $this->installSchema('node', 'node_access');
    $this->installConfig(['node', 'language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    NodeType::create(['type' => 'story', 'name' => 'Story'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $display = $this->container->get('entity_display.repository')->getViewDisplay('node', 'story');
    $this->assertInstanceOf(LayoutBuilderEntityViewDisplay::class, $display);
    $display->enableLayoutBuilder()->setOverridable()->save();

    FieldStorageConfig::create([
      'field_name' => 'field_visual',
      'entity_type' => 'node',
      'type' => 'visualization',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_visual',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Visualization',
    ])->save();
    $this->container->get('entity_display.repository')
      ->getFormDisplay('node', 'page', 'default')
      ->setComponent('field_visual', ['type' => 'visualization'])
      ->save();
    $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'page', 'default')
      ->setComponent('field_visual', ['type' => 'visualization', 'label' => 'hidden'])
      ->save();

    $type = $this->createMediaType('visualization', ['id' => 'chart']);
    $name = $type->getSource()->getConfiguration()['source_field'];
    $field = FieldConfig::loadByName('media', 'chart', $name);
    $this->assertInstanceOf(FieldConfig::class, $field);
    $field->setTranslatable(TRUE)->save();
    $this->addEntityTypeAndBundleToWorkflow($this->createEditorialWorkflow(), 'media', 'chart');
    $media = Media::create([
      'bundle' => 'chart',
      'name' => 'Closures',
      'langcode' => 'en',
      'moderation_state' => 'published',
      $name => [
        'value' => 'system_powered_by_block/sample',
        'alternative' => 'North trail closed.',
        'loading' => 'immediate',
      ],
    ]);
    $media->save();
    $layout = $this->place($media, 'request');
    $page = Node::create([
      'type' => 'page',
      'title' => 'Field host',
      'field_visual' => [
        'value' => 'system_powered_by_block/sample',
        'alternative' => 'North trail closed.',
        'loading' => 'immediate',
      ],
    ]);
    $page->save();

    $role = Role::create(['id' => 'reader', 'label' => 'Reader']);
    $role->grantPermission('view media')->grantPermission('access content')->save();
    $reader = User::create(['name' => 'reader', 'status' => 1, 'roles' => ['reader']]);
    $reader->save();
    $this->container->get('current_user')->setAccount($reader);

    [$layoutHtml] = $this->renderPlacement($layout);
    $this->assertStringContainsString('Powered by', $layoutHtml);
    $view = $this->container->get('entity_type.manager')->getViewBuilder('node')->view($page);
    $fieldHtml = (string) $this->container->get('renderer')->renderRoot($view);
    $this->assertStringContainsString('Powered by', $fieldHtml);
    $this->assertStringNotContainsString('Brouillon privé.', $fieldHtml);

    $media->addTranslation('fr', [
      'name' => 'Brouillon',
      'moderation_state' => 'draft',
      $name => [
        'value' => 'system_powered_by_block/sample',
        'alternative' => 'Brouillon privé.',
        'loading' => 'request',
      ],
    ])->save();
    $languages = $this->container->get('language_manager');
    $this->assertInstanceOf(ConfigurableLanguageManagerInterface::class, $languages);
    $negotiator = $this->createMock(LanguageNegotiatorInterface::class);
    $negotiator->method('initializeType')->willReturn(['test' => ConfigurableLanguage::load('fr')]);
    $languages->setNegotiator($negotiator);
    [$frenchLayout] = $this->renderPlacement($layout);
    $this->assertStringNotContainsString('Brouillon privé.', $frenchLayout);
    $frenchPage = $this->container->get('entity_type.manager')->getViewBuilder('node')->view(Node::load($page->id()));
    $frenchHtml = (string) $this->container->get('renderer')->renderRoot($frenchPage);
    $this->assertStringNotContainsString('Brouillon privé.', $frenchHtml);

    $this->container->get('keyvalue')->get('visualizations_test')->set('approved', FALSE);
    Cache::invalidateTags(['visualizations_test:catalog']);
    $this->assertStringContainsString('North trail closed.', $this->renderPlacement($layout)[0]);
    $this->assertStringNotContainsString('Powered by', $this->renderPlacement($layout)[0]);
    $withdrawn = $this->container->get('entity_type.manager')->getViewBuilder('node')->view(Node::load($page->id()));
    $withdrawnHtml = (string) $this->container->get('renderer')->renderRoot($withdrawn);
    $this->assertStringContainsString('North trail closed.', $withdrawnHtml);
    $this->assertStringNotContainsString('Powered by', $withdrawnHtml);
  }

}
