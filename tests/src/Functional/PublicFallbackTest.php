<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\Tests\BrowserTestBase;
use Drupal\visualizations_providers\PublicItem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Confirms public placements remain usable when scripts never run.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class PublicFallbackTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'layout_builder',
    'layout_discovery',
    'node',
    'visualizations',
    'visualizations_providers',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * A public chart stays a table; maps keep their text when JavaScript is off.
   */
  public function testScriptlessChartAndMap(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->config('visualizations_providers.settings')->set('items', [
      'walk' => [
        'kind' => 'chart',
        'title' => 'Distance',
        'attribution' => 'Survey team, public domain',
        'approved' => TRUE,
        'unit' => 'km',
        'rows' => [
          ['label' => 'South', 'value' => '0'],
          ['label' => 'North', 'value' => '2.45'],
        ],
      ],
      'districts' => [
        'kind' => 'leaflet',
        'title' => 'Districts',
        'attribution' => 'Public domain',
        'approved' => TRUE,
        'tiles' => '/tiles/districts',
        'latitude' => '45.6',
        'longitude' => '-120.6',
        'zoom' => 8,
      ],
    ])->save();
    $this->assertTrue(PublicItem::approved('walk', $this->config('visualizations_providers.settings')->get('items.walk')));

    $this->drupalCreateContentType(['type' => 'page']);
    LayoutBuilderEntityViewDisplay::load('node.page.default')->enableLayoutBuilder()->setOverridable()->save();
    $section = new Section('layout_onecol');
    $section->appendComponent(new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'public_visualization',
      'item' => 'walk',
      'alternative' => 'The north trail is longer.',
    ]));
    $section->appendComponent(new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'public_visualization',
      'item' => 'districts',
      'alternative' => 'District boundaries in the survey area.',
    ]));
    $node = $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Survey page',
      'status' => 1,
      'layout_builder__layout' => [['section' => $section]],
    ]);

    $this->drupalGet($node->toUrl());
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementTextContains('css', 'caption', 'Distance (km)');
    $assert->pageTextContains('The north trail is longer.');
    $assert->pageTextContains('District boundaries in the survey area.');
    $assert->elementNotExists('css', 'iframe');
    $assert->elementNotExists('css', 'script[src*="leaflet"]');
    $this->assertSession()->responseNotContains('<iframe');
    $button = $this->getSession()->getPage()->find('css', '[data-public-viewer] button');
    if ($button) {
      $this->assertTrue($button->hasAttribute('hidden'));
    }
  }

}
