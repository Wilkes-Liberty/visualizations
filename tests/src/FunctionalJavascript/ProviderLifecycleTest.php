<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\DrupalSelenium2Driver;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\FunctionalJavascriptTests\WebDriverWebAssert;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercises consent, mixed placements, AJAX detach and keyboard retry.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class ProviderLifecycleTest extends WebDriverTestBase {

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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalCreateContentType(['type' => 'page']);
    LayoutBuilderEntityViewDisplay::load('node.page.default')
      ->enableLayoutBuilder()
      ->setOverridable()
      ->save();
  }

  /**
   * Consent waits for a click; each engine is requested once.
   */
  public function testConsentAndOneEngineRequest(): void {
    $node = $this->page('Mixed maps', [
      $this->component('lifecycle_alpha', 'Alpha summary.', 'request'),
      $this->component('lifecycle_alpha', 'Second alpha.', 'request'),
      $this->component('lifecycle_beta', 'Beta summary.', 'immediate'),
    ]);
    $this->drupalGet($node->toUrl());
    $assert = new WebDriverWebAssert($this->getSession(), $this->baseUrl);
    $assert->waitForButton('Open Alpha view');
    $assert->pageTextContains('Alpha summary.');
    $this->assertSame(1, $this->resourceCount('alpha.js'));
    $this->assertSame(1, $this->resourceCount('beta.js'));
    $this->assertSame(0, $this->resourceCount('alpha-engine.js'));
    $assert->waitForElement('css', '[data-lifecycle-viewer="beta"] .lifecycle-visualization__canvas');
    $this->assertSame(1, $this->resourceCount('beta-engine.js'));
    $this->assertSame(0, $this->resourceCount('alpha-engine.js'));

    $this->getSession()->getPage()->pressButton('Open Alpha view');
    $assert->waitForElement('css', '[data-lifecycle-viewer="alpha"] .lifecycle-visualization__canvas');
    $this->assertSame(1, $this->resourceCount('alpha-engine.js'));
    $buttons = $this->getSession()->getPage()->findAll('xpath', '//button[text()="Open Alpha view"]');
    $this->assertCount(1, $buttons);
    $buttons[0]->click();
    $assert->waitForElement('css', '[data-lifecycle-viewer="alpha"] .lifecycle-visualization__canvas');
    $this->assertSame(1, $this->resourceCount('alpha-engine.js'));
    $this->assertSame(2, $this->stats()['alpha']['engines']);
  }

  /**
   * AJAX replace and remove release observers; remaining controls fire once.
   */
  public function testAjaxReplaceRemoveAndReattach(): void {
    $this->drupalGet('visualizations-lifecycle-test/ajax');
    $assert = new WebDriverWebAssert($this->getSession(), $this->baseUrl);
    $assert->waitForButton('Open Alpha view');
    $assert->waitForButton('Open Beta view');
    $this->getSession()->getPage()->pressButton('Open Alpha view');
    $this->getSession()->getPage()->pressButton('Open Beta view');
    $assert->waitForElement('css', '[data-lifecycle-viewer="alpha"] .lifecycle-visualization__canvas');
    $assert->waitForElement('css', '[data-lifecycle-viewer="beta"] .lifecycle-visualization__canvas');
    $this->assertSame(1, $this->stats()['alpha']['listeners']);
    $this->assertSame(1, $this->stats()['beta']['observers']);
    $this->assertGreaterThan(0, $this->stats()['beta']['frames']);

    $this->getSession()->getPage()->pressButton('Replace alpha');
    $assert->assertWaitOnAjaxRequest();
    $assert->pageTextContains('Replaced alpha summary.');
    $assert->pageTextNotContains('Original alpha summary.');
    $this->assertSame(0, $this->stats()['alpha']['observers']);
    $this->assertSame(0, $this->stats()['alpha']['frames']);
    $assert->waitForButton('Open Alpha view');

    $this->getSession()->getPage()->pressButton('Remove beta');
    $assert->assertWaitOnAjaxRequest();
    $assert->elementNotExists('css', '[data-lifecycle-viewer="beta"]');
    $this->assertSame(0, $this->stats()['beta']['listeners']);
    $this->assertSame(0, $this->stats()['beta']['observers']);
    $this->assertSame(0, $this->stats()['beta']['frames']);

    $this->getSession()->getPage()->pressButton('Open Alpha view');
    $assert->waitForElement('css', '[data-lifecycle-viewer="alpha"] .lifecycle-visualization__canvas');
    $this->getSession()->getPage()->pressButton('Close interactive view');
    $assert->waitForButton('Open Alpha view');
    $this->getSession()->getPage()->pressButton('Open Alpha view');
    $assert->waitForElement('css', '[data-lifecycle-viewer="alpha"] .lifecycle-visualization__canvas');
    $this->assertSame(1, $this->stats()['alpha']['listeners']);
    $this->assertSame(1, $this->stats()['alpha']['engines']);

    $this->getSession()->getPage()->pressButton('Reattach beta');
    $assert->assertWaitOnAjaxRequest();
    $assert->waitForButton('Open Beta view');
    $this->getSession()->getPage()->pressButton('Open Beta view');
    $assert->waitForElement('css', '[data-lifecycle-viewer="beta"] .lifecycle-visualization__canvas');
    $this->assertSame(1, $this->stats()['beta']['listeners']);
  }

  /**
   * A missing engine keeps the alternative, announces failure and keeps focus.
   */
  public function testFailedLibraryKeyboardRetry(): void {
    $this->container->get('state')->set('visualizations_lifecycle_test.fail', ['alpha']);
    $node = $this->page('Broken alpha', [
      $this->component('lifecycle_alpha', 'Use this summary.', 'request'),
    ]);
    $this->drupalGet($node->toUrl());
    $assert = new WebDriverWebAssert($this->getSession(), $this->baseUrl);
    $button = $assert->waitForButton('Open Alpha view');
    $this->assertNotNull($button);
    $button->click();
    $assert->waitForText('The view is unavailable. Please use the text alternative.');
    $assert->pageTextContains('Use this summary.');
    $assert->elementNotExists('css', '.lifecycle-visualization__canvas');
    $this->assertJsCondition(
      'document.activeElement === document.querySelector("[data-lifecycle-viewer=alpha] button")',
    );
    $this->getSession()->executeScript(
      'document.querySelector("[data-lifecycle-viewer=alpha] [role=status]").textContent = ""',
    );
    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(DrupalSelenium2Driver::class, $driver);
    // Send a real Enter key, which a synthetic key event does not reproduce.
    $driver->getWebDriverSession()
      ->element('css selector', '[data-lifecycle-viewer="alpha"] button')
      // W3C drivers read "text". Older drivers read "value".
      ->postValue(['text' => "\u{E007}", 'value' => ["\u{E007}"]]);
    $assert->waitForText('The view is unavailable. Please use the text alternative.');
    $this->assertJsCondition(
      'document.activeElement === document.querySelector("[data-lifecycle-viewer=alpha] button")',
    );
    $this->assertSame(1, $this->stats()['alpha']['listeners']);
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
   * Counts completed resource requests whose URL contains the file name.
   */
  private function resourceCount(string $needle): int {
    return (int) $this->getSession()->evaluateScript(
      'performance.getEntriesByType("resource").filter(function (entry) { return entry.name.indexOf(' . json_encode($needle) . ') !== -1; }).length',
    );
  }

  /**
   * Returns live listener, observer, frame and engine counts.
   *
   * @return array{alpha: array<string, int>, beta: array<string, int>}
   *   Counts keyed by example provider.
   */
  private function stats(): array {
    $json = $this->getSession()->evaluateScript(
      'JSON.stringify(Drupal.visualizationsLifecycle.stats())',
    );
    $this->assertIsString($json);
    $result = json_decode($json, TRUE);
    $this->assertIsArray($result);
    return $result;
  }

}
