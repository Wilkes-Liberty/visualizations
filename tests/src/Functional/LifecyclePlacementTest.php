<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Confirms zero, single, repeated and mixed pages request each library once.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class LifecyclePlacementTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'layout_builder',
    'layout_discovery',
    'node',
    'visualizations',
    'visualizations_lifecycle_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Empty pages skip viewer assets; mixed pages keep one copy of each library.
   */
  public function testZeroSingleRepeatedAndMixed(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalCreateContentType(['type' => 'page']);
    LayoutBuilderEntityViewDisplay::load('node.page.default')
      ->enableLayoutBuilder()
      ->setOverridable()
      ->save();

    $zero = $this->page('Empty page', []);
    $this->drupalGet($zero->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertNoLifecycleScript();
    $this->assertSame(0, $this->lifecycleScripts('alpha-engine.js'));
    $this->assertSame(0, $this->lifecycleScripts('beta-engine.js'));

    $single = $this->page('Alpha page', [
      $this->component('lifecycle_alpha', 'Only alpha is placed.', 'request'),
    ]);
    $this->drupalGet($single->toUrl());
    $this->assertSession()->pageTextContains('Only alpha is placed.');
    $this->assertSame(1, $this->lifecycleScripts('alpha.js'));
    $this->assertSame(1, $this->lifecycleScripts('common.js'));
    $this->assertSame(0, $this->lifecycleScripts('beta.js'));
    $this->assertSame(0, $this->lifecycleScripts('alpha-engine.js'));
    $button = $this->getSession()->getPage()->find('css', '[data-lifecycle-viewer="alpha"] button');
    $this->assertNotNull($button);
    $this->assertTrue($button->hasAttribute('hidden'));
    $this->assertSession()->elementExists('css', '[data-lifecycle-viewer="alpha"][data-loading="request"]');

    $repeated = $this->page('Repeated alpha', [
      $this->component('lifecycle_alpha', 'First alpha.', 'request'),
      $this->component('lifecycle_alpha', 'Second alpha.', 'immediate'),
    ]);
    $this->drupalGet($repeated->toUrl());
    $this->assertSession()->pageTextContains('First alpha.');
    $this->assertSession()->pageTextContains('Second alpha.');
    $this->assertSame(1, $this->lifecycleScripts('alpha.js'));
    $this->assertSame(0, $this->lifecycleScripts('beta.js'));
    $this->assertSession()->elementExists('css', '[data-lifecycle-viewer="alpha"][data-loading="request"]');
    $this->assertSession()->elementExists('css', '[data-lifecycle-viewer="alpha"][data-loading="immediate"]');

    $mixed = $this->page('Mixed page', [
      $this->component('lifecycle_alpha', 'Alpha beside beta.', 'request'),
      $this->component('lifecycle_beta', 'Beta beside alpha.', 'request'),
    ]);
    $this->drupalGet($mixed->toUrl());
    $this->assertSame(1, $this->lifecycleScripts('alpha.js'));
    $this->assertSame(1, $this->lifecycleScripts('beta.js'));
    $this->assertSame(1, $this->lifecycleScripts('common.js'));
    $this->assertSame(0, $this->lifecycleScripts('alpha-engine.js'));
    $this->assertSame(0, $this->lifecycleScripts('beta-engine.js'));
  }

  /**
   * Creates a published page with the given Layout Builder components.
   */
  private function page(string $title, array $components): NodeInterface {
    $section = new Section('layout_onecol');
    foreach ($components as $component) {
      $section->appendComponent($component);
    }
    return $this->drupalCreateNode([
      'type' => 'page',
      'title' => $title,
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);
  }

  /**
   * Builds one example provider block for a layout section.
   */
  private function component(
    string $plugin,
    string $alternative,
    string $loading,
  ): SectionComponent {
    return new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => $plugin,
      'alternative' => $alternative,
      'loading' => $loading,
    ]);
  }

  /**
   * Counts script tags for one lifecycle file on the current page.
   */
  private function lifecycleScripts(string $file): int {
    $count = 0;
    foreach ($this->getSession()->getPage()->findAll('css', 'script[src]') as $script) {
      $src = (string) $script->getAttribute('src');
      if (str_contains($src, 'visualizations_lifecycle_test') && str_contains($src, $file)) {
        $count++;
      }
    }
    return $count;
  }

  /**
   * Asserts that no example-provider scripts were added.
   */
  private function assertNoLifecycleScript(): void {
    foreach ($this->getSession()->getPage()->findAll('css', 'script[src]') as $script) {
      $src = (string) $script->getAttribute('src');
      $this->assertFalse(str_contains($src, 'visualizations_lifecycle_test'), $src);
    }
  }

}
