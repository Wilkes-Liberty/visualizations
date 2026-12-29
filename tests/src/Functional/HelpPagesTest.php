<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\upload_guard\PackageInspector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Module help pages and package import return 200 for administrators.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class HelpPagesTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'help',
    'visualizations',
    'visualizations_providers',
    'media',
    'file',
    'image',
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
    parent::setUp();
    $permissions = [
      'access administration pages',
      'access help pages',
    ];
    if (class_exists(PackageInspector::class) && $this->container->get('extension.list.module')->exists('visualizations_package')) {
      $this->container->get('module_installer')->install(['visualizations_package']);
      $permissions[] = 'import visualization packages';
    }
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser($permissions));
  }

  /**
   * Help pages for enabled visualization modules are not 404.
   */
  public function testHelpPagesReturn200(): void {
    $assert = $this->assertSession();
    $this->drupalGet('admin/help/visualizations');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Reuse approved visualizations');
    $this->drupalGet('admin/help/visualizations_providers');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('approved catalog');
    if (!$this->container->get('module_handler')->moduleExists('visualizations_package')) {
      return;
    }
    $this->drupalGet('admin/help/visualizations_package');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('private ZIP');
    $this->drupalGet('admin/content/visualizations/import');
    $assert->statusCodeEquals(200);
  }

}
