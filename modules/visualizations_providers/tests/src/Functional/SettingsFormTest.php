<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_providers\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks labels, descriptions and named errors on the public catalog form.
 *
 * @group visualizations_providers
 */
#[Group('visualizations_providers')]
#[RunTestsInSeparateProcesses]
final class SettingsFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer public visualizations',
      'access administration pages',
    ]));
  }

  /**
   * Kind, title, unit and map fields expose visible labels and descriptions.
   */
  public function testLabelsAndDescriptions(): void {
    $this->drupalGet('admin/config/media/visualizations/providers');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->fieldExists('Provider');
    $assert->pageTextContains('Choose how visitors will see this item.');
    $assert->fieldExists('Title');
    $assert->pageTextContains('Public heading shown with the visualization.');
    $assert->fieldExists('Chart unit');
    $assert->pageTextContains('Unit for the chart values, such as km, % or counts.');
    $assert->fieldExists('Latitude');
    $assert->pageTextContains('Initial map latitude in decimal degrees from −85 to 85');
    $assert->fieldExists('Longitude');
    $assert->pageTextContains('Initial map longitude in decimal degrees from −180 to 180');
    $assert->fieldExists('Zoom');
    $assert->pageTextContains('Initial map zoom as a whole number from 0 (world) to 18 (street).');
    $this->assertNoRelativeModuleAssets();
  }

  /**
   * Invalid values attach an error that names the matching form element.
   */
  public function testInvalidSubmitNamesTheField(): void {
    $assert = $this->assertSession();
    $this->drupalGet('admin/config/media/visualizations/providers');
    $this->submitForm([
      'id' => 'walk',
      'kind' => 'chart',
      'title' => '<script>nope</script>',
      'attribution' => 'Survey team, public domain',
      'unit' => 'km',
      'observations' => "South|0\nNorth|2.45",
    ], 'Save configuration');
    $assert->pageTextContains('The Title field must be a single line of plain text');
    $assert->elementExists('css', '[name="title"][aria-invalid="true"], .form-item--error input[name="title"]');

    $this->submitForm([
      'id' => 'walk',
      'kind' => 'chart',
      'title' => 'Distance',
      'attribution' => 'Survey team, public domain',
      'unit' => '',
      'observations' => "South|0\nNorth|2.45",
    ], 'Save configuration');
    $assert->pageTextContains('The Chart unit field must be a short plain-text unit');
    $assert->elementExists('css', '[name="unit"][aria-invalid="true"], .form-item--error input[name="unit"]');

    $this->submitForm([
      'id' => 'districts',
      'kind' => 'leaflet',
      'title' => 'Districts',
      'attribution' => 'Public domain',
      'tiles' => '/tiles/streets',
      'latitude' => '90',
      'longitude' => '0',
      'zoom' => '8',
    ], 'Save configuration');
    $assert->pageTextContains('The Latitude field must be a decimal degree from −85 to 85');
    $assert->elementExists('css', '[name="latitude"][aria-invalid="true"], .form-item--error input[name="latitude"]');
  }

  /**
   * Root-relative asset URLs stay valid on nested administration paths.
   */
  private function assertNoRelativeModuleAssets(): void {
    foreach ($this->getSession()->getPage()->findAll('css', 'link[href], script[src], img[src]') as $element) {
      $url = $element->getAttribute('href') ?: $element->getAttribute('src');
      if (!$url || str_contains($url, '://') || str_starts_with($url, '//') || str_starts_with($url, '#')) {
        continue;
      }
      $this->assertTrue(str_starts_with($url, '/'), 'Asset URLs must be root-relative so nested admin paths do not 404: ' . $url);
    }
  }

}
