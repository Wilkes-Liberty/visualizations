<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\visualizations\Controller\Placements;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Filters the layout inventory by provider, language and host title.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class PlacementInventoryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'media',
    'node',
    'block',
    'language',
    'layout_discovery',
    'layout_builder',
    'visualizations',
    'visualizations_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'node', 'language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    NodeType::create(['type' => 'story', 'name' => 'Story'])->save();
    $display = LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'story',
      'mode' => 'default',
      'status' => TRUE,
    ]);
    $display->enableLayoutBuilder()->setOverridable()->save();
    Role::load('anonymous')
      ->grantPermission('access content')
      ->grantPermission('access visualization reports')
      ->save();
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
  }

  /**
   * Title, provider and language filters hide unrelated hosts.
   */
  public function testProviderLanguageAndHostFilters(): void {
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent(
      'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
      'content',
      ['id' => 'system_powered_by_block'],
    ));
    $english = Node::create([
      'type' => 'story',
      'title' => 'Trail guide',
      'langcode' => 'en',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);
    $english->addTranslation('fr', [
      'title' => 'Guide des sentiers',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);
    $english->save();
    Node::create([
      'type' => 'story',
      'title' => 'River overlook',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ])->save();

    $all = $this->report();
    $this->assertStringContainsString('Trail guide', $all);
    $this->assertStringContainsString('River overlook', $all);
    $this->assertStringContainsString('Original language of each page', $all);
    $this->assertStringNotContainsString('Guide des sentiers', $all);

    $byTitle = $this->report(['title' => 'River']);
    $this->assertStringContainsString('River overlook', $byTitle);
    $this->assertStringNotContainsString('Trail guide', $byTitle);

    $byType = $this->report(['type' => 'visualizations_media']);
    $this->assertStringNotContainsString('Trail guide', $byType);
    $this->assertStringNotContainsString('River overlook', $byType);

    $french = $this->report(['langcode' => 'fr']);
    $this->assertStringContainsString('Guide des sentiers', $french);
    $this->assertStringNotContainsString('Trail guide', $french);
    $this->assertStringNotContainsString('River overlook', $french);

    $this->container->get('state')->set('visualizations_test.hide_title', TRUE);
    $this->assertFalse($english->get('title')->access('view'));
    $this->assertStringNotContainsString('Trail guide', $this->report());
    $this->assertStringNotContainsString('Guide des sentiers', $this->report(['langcode' => 'fr']));
  }

  /**
   * Renders the layout inventory for the current anonymous reporter.
   */
  private function report(array $query = []): string {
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

}
