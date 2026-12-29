<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\upload_guard\PackageInspector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Serves Help for Visualizations and its submodules.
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
    'visualizations',
    'visualizations_providers',
    'help',
    'block',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Serves parent and provider help pages.
   */
  public function testProviderHelpPage(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser(['access help pages']));
    $assert = $this->assertSession();
    $this->drupalGet('admin/help/visualizations');
    $assert->statusCodeEquals(200);
    $this->drupalGet('admin/help/visualizations_providers');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('approved catalog');
    $assert->linkExists('Visualizations');
  }

  /**
   * Serves package help when Upload Guard inspection is available.
   */
  public function testPackageHelpPage(): void {
    if (!class_exists(PackageInspector::class)) {
      $this->markTestSkipped('Package help requires ' . PackageInspector::class);
    }
    $this->container->get('module_installer')->install([
      'visualizations_package',
      'upload_guard',
      'upload_guard_storage',
      'upload_guard_downloads',
      'content_moderation',
      'workflows',
    ]);
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'access help pages',
      'import visualization packages',
    ]));
    $this->drupalGet('admin/help/visualizations_package');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('unpublished Media revision');
    $this->assertSession()->linkExists('Visualizations');
    $this->drupalGet('admin/content/visualizations/import');
    $this->assertSession()->statusCodeEquals(200);
  }

}
