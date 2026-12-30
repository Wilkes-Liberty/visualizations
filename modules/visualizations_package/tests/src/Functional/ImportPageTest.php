<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\upload_guard\PackageInspector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Confirms the package Import page is a Content local task.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
#[RunTestsInSeparateProcesses]
final class ImportPageTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'visualizations',
    'visualizations_package',
    'upload_guard',
    'upload_guard_storage',
    'upload_guard_downloads',
    'content_moderation',
    'workflows',
    'media',
    'file',
    'image',
    'path_alias',
    'field',
    'node',
    'text',
    'filter',
    'layout_builder',
    'layout_discovery',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!class_exists(PackageInspector::class)) {
      self::markTestSkipped('Package integration requires ' . PackageInspector::class);
    }
    parent::setUp();
  }

  /**
   * Editors with import access see the Import tab on /admin/content.
   */
  public function testImportContentLocalTask(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalPlaceBlock('local_tasks_block');
    $assert = $this->assertSession();
    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content/visualizations/import');
    $assert->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'access content overview',
      'import visualization packages',
    ]));
    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(200);
    $assert->linkByHrefExists('admin/content/visualizations/import');
    $this->clickLink('Import a visualization package');
    $assert->statusCodeEquals(200);
    $assert->addressEquals('admin/content/visualizations/import');
    $assert->linkNotExists('Add a 3D model');
    $assert->linkNotExists('Assemble a 3D scene');
    $assert->fieldExists('Private ZIP package');
    $assert->pageTextContains('Include one glTF model with local resources or one shapefile');
    $assert->fieldExists('Replace existing package');
    $assert->pageTextContains('Leave empty to create new media.');
    $this->submitForm([], 'Preview package');
    $assert->pageTextContains('Private ZIP package field is required.');
    $assert->elementExists('css', '[name="files[archive]"][aria-invalid="true"], .form-item--error [name="files[archive]"], .form-item--error input[type="file"]');
  }

}
