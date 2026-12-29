<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Confirms module libraries and pages do not reference missing assets.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class ModuleAssetTest extends BrowserTestBase {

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
  protected $defaultTheme = 'starterkit_theme';

  /**
   * Declared CSS and JS files exist on disk and contain no dangling maps.
   */
  public function testLibraryFilesExist(): void {
    $discovery = $this->container->get('library.discovery');
    foreach (['visualizations', 'visualizations_providers'] as $extension) {
      foreach ($discovery->getLibrariesByExtension($extension) as $library) {
        foreach ($library['js'] ?? [] as $file) {
          $this->assertDeclaredAsset($file, FALSE);
        }
        foreach ($library['css'] ?? [] as $file) {
          $this->assertDeclaredAsset($file, TRUE);
        }
      }
    }
  }

  /**
   * Module routes do not emit relative asset URLs that 404.
   */
  public function testModuleRoutesHaveNoMissingAssets(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer public visualizations',
      'access visualization reports',
      'access administration pages',
      'access help pages',
    ]));
    foreach ([
      'admin/config/media/visualizations/providers',
      'admin/content/visualizations',
      'admin/content/visualizations/library',
      'admin/content/visualizations/media-placements',
      'admin/help/visualizations',
    ] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(200);
      foreach ($this->getSession()->getPage()->findAll('css', 'link[href], script[src], img[src]') as $element) {
        $url = $element->getAttribute('href') ?: $element->getAttribute('src');
        if (!$url || str_contains($url, '://') || str_starts_with($url, '//') || str_starts_with($url, '#')) {
          continue;
        }
        $this->assertTrue(str_starts_with($url, '/'), sprintf('Relative asset %s on %s would 404.', $url, $path));
        if (str_contains($url, 'visualizations')) {
          $base = (string) parse_url($this->baseUrl, PHP_URL_PATH);
          $file = $this->root . substr((string) parse_url($url, PHP_URL_PATH), strlen($base));
          $this->assertFileExists($file, sprintf('Missing asset %s referenced from %s.', $url, $path));
        }
      }
    }
  }

  /**
   * Asserts one library file exists and does not point at a missing map.
   */
  private function assertDeclaredAsset(array $file, bool $css): void {
    $path = $this->root . '/' . $file['data'];
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    if (preg_match_all('/sourceMappingURL=(\S+)/', $contents, $matches)) {
      foreach ($matches[1] as $map) {
        if (str_starts_with($map, 'data:')) {
          continue;
        }
        $this->assertFileExists(dirname($path) . '/' . $map);
      }
    }
    if ($css && preg_match_all('/url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)/', $contents, $urls)) {
      foreach ($urls[1] as $url) {
        if (str_starts_with($url, 'data:') || str_starts_with($url, '/')) {
          continue;
        }
        $this->assertFileExists(dirname($path) . '/' . $url);
      }
    }
  }

}
