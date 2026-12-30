<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\DrupalSelenium2Driver;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\FunctionalJavascriptTests\WebDriverWebAssert;
use Drupal\models_3d_scene\SceneArchive;
use Drupal\upload_guard\PackageInspector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks narrow-screen reflow and keyboard access to the scene editor.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
#[RunTestsInSeparateProcesses]
final class SceneKeyboardTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'visualizations_package',
    'models_3d_library',
    'models_3d_scene',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    // Drupal also discovers these tests on sites without either integration.
    if (!class_exists(SceneArchive::class) || !class_exists(PackageInspector::class)) {
      self::markTestSkipped('Install 3D Model Scenes and Upload Guard to test the optional editor links.');
    }
    parent::setUp();
  }

  /**
   * Keyboard users can tab from the single model editor to the scene editor.
   */
  public function testModelKeys(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'access visualization reports',
      'import visualization packages',
      'create model_scene media',
      'create model media',
      'assemble 3d scenes',
    ]));
    $this->getSession()->resizeWindow(320, 800);
    $browser = $this->getSession()->getDriver();
    $this->assertInstanceOf(DrupalSelenium2Driver::class, $browser);
    $driver = $browser->getWebDriverSession();
    $assert = new WebDriverWebAssert($this->getSession(), $this->baseUrl);
    foreach (['library', 'import'] as $page) {
      $this->drupalGet('admin/content/visualizations/' . $page);
      $assert->linkExists('Add a 3D model');
      $assert->linkExists('Assemble a 3D scene');
      $this->assertJsCondition('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
      $driver->element('css selector', 'a[href$="/media/add/model"]')
        ->postValue(['text' => "\u{E004}", 'value' => ["\u{E004}"]]);
      $this->assertJsCondition('document.activeElement === document.querySelector(\'a[href$="/media/add/model_scene"]\')');
      $driver->element('css selector', 'a[href$="/media/add/model_scene"]')
        ->postValue(['text' => "\u{E007}", 'value' => ["\u{E007}"]]);
      $assert->waitForElement('css', 'input[type="file"]');
      $assert->addressEquals('media/add/model_scene');
      $assert->elementExists('css', 'input[type="file"]');
    }
  }

}
