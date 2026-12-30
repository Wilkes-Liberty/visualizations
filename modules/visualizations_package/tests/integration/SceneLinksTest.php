<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\models_3d_scene\SceneArchive;
use Drupal\upload_guard\PackageInspector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks model workflow discovery and permission boundaries.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
#[RunTestsInSeparateProcesses]
final class SceneLinksTest extends BrowserTestBase {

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
   * Model authoring choices must reflect both Media and scene access.
   */
  public function testModelRoutes(): void {
    $this->drupalPlaceBlock('system_main_block');
    $pages = ['admin/content/visualizations/library', 'admin/content/visualizations/import'];
    $permissions = [
      'access administration pages',
      'access visualization reports',
      'import visualization packages',
      'create model_scene media',
    ];
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser($permissions));
    foreach ($pages as $page) {
      $this->drupalGet($page);
      $assert->statusCodeEquals(200);
      $assert->linkNotExists('Add a 3D model');
      $assert->linkNotExists('Assemble a 3D scene');
    }
    $permissions[] = 'assemble 3d scenes';
    $permissions[] = 'create model media';
    $this->drupalLogin($this->drupalCreateUser($permissions));
    foreach ($pages as $page) {
      $this->drupalGet($page);
      $assert->statusCodeEquals(200);
      $assert->linkExists('Add a 3D model');
      $assert->linkExists('Assemble a 3D scene');
      $this->clickLink('Assemble a 3D scene');
      $assert->statusCodeEquals(200);
      $assert->addressEquals('media/add/model_scene');
      $assert->elementExists('css', 'input[type="file"]');
      $this->drupalGet($page);
      $this->clickLink('Add a 3D model');
      $assert->statusCodeEquals(200);
      $assert->addressEquals('media/add/model');
      $assert->elementExists('css', 'input[type="file"]');
    }
  }

}
