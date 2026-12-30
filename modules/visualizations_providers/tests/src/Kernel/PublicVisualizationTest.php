<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_providers\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Session\UserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\visualizations_providers\Form\Settings;
use Drupal\visualizations_providers\Plugin\Block\PublicVisualization;
use Drupal\visualizations_providers\PublicItem;
use Drupal\visualizations_providers\PublicItemData;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks approval, provider discovery, accessible output and fallback.
 *
 * @group visualizations_providers
 */
#[Group('visualizations_providers')]
#[RunTestsInSeparateProcesses]
final class PublicVisualizationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'node', 'user', 'field', 'text', 'filter', 'block', 'file',
    'image', 'media', 'layout_discovery', 'layout_builder',
    'visualizations', 'visualizations_providers',
  ];

  /**
   * A public chart with differently scaled nonnegative values.
   */
  private const CHART = [
    'kind' => 'chart',
    'title' => 'Distance',
    'attribution' => 'Survey team, public domain',
    'approved' => TRUE,
    'unit' => 'km',
    'rows' => [
      ['label' => 'South', 'value' => '0'],
      ['label' => 'North', 'value' => '2.45'],
    ],
  ];

  /**
   * A map with an origin-relative tile source.
   */
  private const MAP = [
    'kind' => 'leaflet',
    'source_url' => 'https://example.org/districts',
    'title' => 'Districts',
    'attribution' => 'Public domain',
    'approved' => TRUE,
    'tiles' => '/tiles/districts',
    'latitude' => '45.6',
    'longitude' => '-120.6',
    'zoom' => 8,
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'visualizations_providers']);
  }

  /**
   * Published data omits internal keys even when configuration contains them.
   */
  public function testDecoupled(): void {
    $settings = $this->config('visualizations_providers.settings');
    $map = self::MAP + ['source' => 'Unused report URL'];
    $settings->set('items.districts', $map)->save();
    $controller = PublicItemData::create($this->container);
    $response = $controller->get('districts');
    $this->assertSame(200, $response->getStatusCode());
    $data = json_decode($response->getContent(), TRUE);
    $this->assertSame('leaflet', $data['kind']);
    $this->assertSame('/tiles/districts', $data['tiles']);
    $this->assertArrayNotHasKey('source', $data);
    $this->assertSame('https://example.org/districts', $data['source_url']);
    $this->assertContains('config:visualizations_providers.settings', $response->getCacheableMetadata()->getCacheTags());
    $settings->set('items.districts.approved', FALSE)->save();
    $this->assertSame(404, $controller->get('districts')->getStatusCode());
    $settings->set('items.districts', ['tiles' => 'https://example.org'] + self::MAP)->save();
    $this->assertSame(404, $controller->get('districts')->getStatusCode());
  }

  /**
   * Uses the block, catalog and Twig renderer instead of simulating markup.
   */
  public function testChartAndWithdrawal(): void {
    $config = $this->config('visualizations_providers.settings');
    $config->set('items.walk', self::CHART)->save();
    $catalog = $this->container->get('visualizations.catalog');
    $this->assertSame(['public_visualization/walk' => 'Distance'], array_values($catalog->options())[0]);
    $build = $catalog->render('public_visualization/walk', 'Longer in the north.', 'immediate');
    $this->assertContains('config:visualizations_providers.settings', $build['#cache']['tags']);
    $this->assertContains('languages:language_interface', $build['#cache']['contexts']);
    $this->assertArrayNotHasKey('#attached', $build['viewer']);
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->assertStringContainsString('<caption>Distance (km)</caption>', $html);
    $this->assertStringContainsString('<th scope="row">North</th>', $html);
    $this->assertStringContainsString('max="2.45" value="0"></meter> 0', $html);
    $this->assertStringContainsString('max="2.45" value="2.45"></meter> 2.45', $html);
    $this->assertStringContainsString('Survey team', $html);
    $this->assertStringContainsString('Longer in the north.', $html);

    $block = $this->container->get('plugin.manager.block')->createInstance('public_visualization', [
      'item' => 'walk',
      'alternative' => 'No data available.',
    ]);
    $this->assertSame('public_visualization', $block->build()['#theme']);
    $config->set('items.walk.approved', FALSE)->save();
    $this->assertSame([], $catalog->options());
    $this->assertSame(['#plain_text' => 'No data available.'], $block->build());
    $fallback = $catalog->render('public_visualization/walk', 'Only text.', 'request');
    $this->assertSame('Only text.', $fallback['fallback']['#plain_text']);
    $this->assertContains('config:visualizations_providers.settings', $fallback['#cache']['tags']);
  }

  /**
   * A placement can never enable an automatic report or custom URL.
   */
  public function testReports(): void {
    foreach ([
      'tableau' => 'https://public.tableau.com/views/Workbook/View',
      'powerbi' => 'https://app.powerbi.com/view?r=0123456789abcdef',
    ] as $kind => $source) {
      $item = [
        'title' => 'Public report',
        'kind' => $kind,
        'source' => $source,
        'attribution' => 'Survey',
        'approved' => TRUE,
      ];
      $this->config('visualizations_providers.settings')->set('items.report', $item)->save();
      $catalog = $this->container->get('visualizations.catalog');
      $this->assertArrayNotHasKey('content_doctor_report_sources', $catalog->providers()['public_visualization']['items']['report']);
      $this->config('visualizations_providers.settings')->set('items.report.match_legacy', TRUE)->save();
      $approved = $catalog->providers()['public_visualization']['items']['report'];
      $this->assertSame([$source], $approved['content_doctor_report_sources']);
      $build = $catalog->render('public_visualization/report', 'Summary.', 'immediate');
      $this->assertSame(['visualizations_providers/viewer'], $build['viewer']['#attached']['library']);
      $html = (string) $this->container->get('renderer')->renderRoot($build);
      $this->assertStringContainsString('data-source="' . $source . '"', $html);
      $this->assertStringContainsString('hidden aria-expanded="false"', $html);
      $this->assertStringContainsString('IP address', $html);
      $this->assertStringNotContainsString('<iframe', $html);
      $this->assertStringNotContainsString('<script', $html);
      foreach ([
        $source . '&token=abc',
        $source . '#redirect',
        str_replace('.com/', '.com.invalid/', $source),
        str_replace('https://', 'http://', $source),
        $source . "\n",
      ] as $invalid) {
        $item['source'] = $invalid;
        $this->assertFalse(PublicItem::approved('report', $item));
      }
      $this->config('visualizations_providers.settings')->set('items.report.source', 'https://example.org/private')->save();
      $fallback = $catalog->render('public_visualization/report', 'Summary.', 'immediate');
      $this->assertSame('Summary.', $fallback['fallback']['#plain_text']);
    }
  }

  /**
   * Ensures invalid values and nonlocal tiles never reach a viewer.
   */
  public function testPolicy(): void {
    foreach (['not/valid', 'a.b', '1', '', str_repeat('a', 65)] as $id) {
      $this->assertFalse(PublicItem::approved($id, self::CHART));
    }
    foreach ([
      ['approved' => 'true'],
      ['kind' => 'unknown'],
      ['unit' => ' '],
      ['attribution' => '<script>'],
      ['rows' => []],
      ['rows' => [['label' => 'A', 'value' => '-1']]],
      ['rows' => [['label' => 'A', 'value' => '1e150']]],
      ['rows' => array_fill(0, 2, self::CHART['rows'][0])],
      ['rows' => array_fill(0, 51, self::CHART['rows'][0])],
    ] as $override) {
      $this->assertFalse(PublicItem::approved('walk', $override + self::CHART));
    }
    foreach ([
      ['source_url' => 'http://example.org/'],
      ['source_url' => 'https://example.org/districts?key=secret'],
      ['source_url' => 'https://example.org/#token'],
      ['source_url' => 'https://editor@example.org/'],
      ['source_url' => 'https://example.org:8443/'],
      ['source_url' => 'javascript:void(0)'],
      ['source_url' => NULL],
      ['tiles' => '//example.org/tiles'],
      ['tiles' => '/tiles/../secret'],
      ['tiles' => '/tiles/base?token=value'],
      ['latitude' => '86'],
      ['longitude' => '-181'],
      ['zoom' => 19],
      ['zoom' => '10'],
    ] as $override) {
      $this->assertFalse(PublicItem::approved('map', $override + self::MAP));
    }
    foreach (['leaflet', 'maplibre'] as $kind) {
      $item = ['kind' => $kind] + self::MAP;
      $this->config('visualizations_providers.settings')->set('items.map', $item)->save();
      $build = $this->container->get('visualizations.catalog')->render('public_visualization/map', 'Districts.', 'request');
      $this->assertSame($kind, $build['viewer']['#item']['kind']);
      $html = (string) $this->container->get('renderer')->renderRoot($build);
      $this->assertStringContainsString('Districts.', $html);
      $this->assertStringContainsString('<a href="https://example.org/districts" rel="noreferrer">Public domain</a>', $html);
      $this->assertStringNotContainsString('<script', $html);
      if (!isset($build['viewer']['#attached']['library'])) {
        $this->assertStringContainsString('interactive map is unavailable', $html);
        $this->assertStringNotContainsString('<button', $html);
      }
    }
  }

  /**
   * Local assets permit activation without preloading the SDK or tiles.
   */
  public function testLocalMaps(): void {
    $definition = $this->container->get('plugin.manager.block')->getDefinition('public_visualization');
    $block = new PublicVisualization([
      'item' => 'map',
      'alternative' => 'Districts.',
    ], 'public_visualization', $definition, $this->container->get('config.factory'), 'public://assets');
    foreach (PublicItem::MAPS as $kind => $sdk) {
      $item = ['kind' => $kind] + self::MAP;
      $this->config('visualizations_providers.settings')->set('items.map', $item)->save();
      $file = 'public://assets/' . $sdk;
      mkdir(dirname($file), 0770, TRUE);
      file_put_contents($file . '.js', '');
      $this->assertArrayNotHasKey('#attached', $block->build());
      file_put_contents($file . '.css', '');
      $build = $block->build();
      $this->assertSame(['visualizations_providers/viewer'], $build['#attached']['library']);
      $html = (string) $this->container->get('renderer')->renderRoot($build);
      $this->assertStringContainsString('data-public-viewer="' . $kind . '"', $html);
      $this->assertStringContainsString('data-tiles="/tiles/districts"', $html);
      $this->assertStringContainsString('data-longitude="-120.6"', $html);
      $this->assertStringNotContainsString('<script', $html);
      $this->assertStringNotContainsString('<img', $html);
    }
  }

  /**
   * Proves a form submission stores only the selected provider's data.
   */
  public function testApprovalForm(): void {
    $access = $this->container->get('access_manager');
    $this->container->get('router.builder')->rebuild();
    Role::create(['id' => 'reviewer', 'label' => 'Reviewer'])
      ->grantPermission('access visualization reports')
      ->save();
    Role::create(['id' => 'approver', 'label' => 'Approver'])
      ->grantPermission('administer public visualizations')
      ->save();
    $reviewer = new UserSession(['uid' => 7, 'roles' => ['reviewer']]);
    $approver = new UserSession(['uid' => 8, 'roles' => ['approver']]);
    $this->assertFalse($access->checkNamedRoute('visualizations_providers.settings', [], $reviewer));
    $this->assertTrue($access->checkNamedRoute('visualizations_providers.settings', [], $approver));
    $state = (new FormState())->setValues([
      'id' => 'walk',
      'observations' => "South|0\nNorth|2.45",
      'source' => 'ignore',
    ] + self::CHART);
    $this->container->get('form_builder')->submitForm(Settings::class, $state);
    $this->assertSame([], $state->getErrors());
    $this->assertEquals(self::CHART, $this->config('visualizations_providers.settings')->get('items.walk'));
    $this->container->get('request_stack')->getCurrentRequest()->query->set('item', 'walk');
    $state = (new FormState())->setValues(['approved' => NULL] + $state->getValues());
    $this->container->get('form_builder')->submitForm(Settings::class, $state);
    $this->assertSame([], $state->getErrors());
    $this->assertSame([], $this->container->get('visualizations.catalog')->options());
  }

  /**
   * Invalid values mark the named form element.
   */
  public function testInvalidSubmissionNamesFields(): void {
    $builder = $this->container->get('form_builder');
    $state = (new FormState())->setValues([
      'id' => 'walk',
      'kind' => 'chart',
      'title' => '<script>',
      'attribution' => 'Survey team, public domain',
      'approved' => TRUE,
      'unit' => 'km',
      'observations' => "South|0\nNorth|2.45",
    ]);
    $builder->submitForm(Settings::class, $state);
    $errors = $state->getErrors();
    $this->assertArrayHasKey('title', $errors);
    $this->assertStringContainsString('Title field', (string) $errors['title']);

    $state = (new FormState())->setValues([
      'id' => 'walk',
      'kind' => 'chart',
      'title' => 'Distance',
      'attribution' => 'Survey team, public domain',
      'approved' => TRUE,
      'unit' => '',
      'observations' => "South|0\nNorth|2.45",
    ]);
    $builder->submitForm(Settings::class, $state);
    $errors = $state->getErrors();
    $this->assertArrayHasKey('unit', $errors);
    $this->assertStringContainsString('Chart unit field', (string) $errors['unit']);

    $state = (new FormState())->setValues([
      'id' => 'districts',
      'kind' => 'leaflet',
      'title' => 'Districts',
      'attribution' => 'Public domain',
      'approved' => TRUE,
      'tiles' => '/tiles/streets',
      'latitude' => '90',
      'longitude' => '0',
      'zoom' => '8',
    ]);
    $builder->submitForm(Settings::class, $state);
    $errors = $state->getErrors();
    $this->assertArrayHasKey('latitude', $errors);
    $this->assertStringContainsString('Latitude field', (string) $errors['latitude']);
  }

  /**
   * Empty or restricted series never reach the native table.
   */
  public function testEmptyRestrictedAndIndependentCharts(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('charts'));
    $this->assertFalse(PublicItem::approved('empty', ['rows' => []] + self::CHART));
    $this->config('visualizations_providers.settings')->set('items.empty', [
      'kind' => 'chart',
      'title' => 'Empty',
      'attribution' => 'None',
      'approved' => TRUE,
      'unit' => 'km',
      'rows' => [],
    ])->save();
    $this->assertSame([], $this->container->get('visualizations.catalog')->options());
    $restricted = self::CHART;
    $restricted['rows'][0]['value'] = '-2';
    $this->assertFalse(PublicItem::approved('secret', $restricted));
    $this->config('visualizations_providers.settings')->set('items.secret', $restricted)->save();
    $exported = $this->config('visualizations_providers.settings')->get('items.secret');
    $this->assertSame('-2', $exported['rows'][0]['value']);
    $build = $this->container->get('visualizations.catalog')->render('public_visualization/secret', 'Restricted values omitted.', 'immediate');
    $this->assertSame('Restricted values omitted.', $build['fallback']['#plain_text']);
    $this->assertStringNotContainsString('-2', (string) $this->container->get('renderer')->renderRoot($build));
  }

  /**
   * Enabling Charts must not replace the native table or hide restricted rows.
   */
  public function testChartsModuleLeavesNativeMarkup(): void {
    if (!$this->container->get('extension.list.module')->exists('charts')) {
      self::markTestSkipped('Charts is not installed in this dependency set.');
    }
    $this->container->get('module_installer')->install(['charts']);
    $this->assertTrue($this->container->get('module_handler')->moduleExists('charts'));
    $this->config('visualizations_providers.settings')->set('items.walk', self::CHART)->save();
    $build = $this->container->get('visualizations.catalog')->render('public_visualization/walk', 'Longer in the north.', 'immediate');
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->assertStringContainsString('<caption>Distance (km)</caption>', $html);
    $this->assertStringContainsString('<meter', $html);
    $this->assertStringNotContainsString('charts-chart', $html);
    $restricted = self::CHART;
    $restricted['rows'][0]['value'] = '-2';
    $this->config('visualizations_providers.settings')->set('items.secret', $restricted)->save();
    $fallback = $this->container->get('visualizations.catalog')->render('public_visualization/secret', 'Restricted values omitted.', 'immediate');
    $this->assertSame('Restricted values omitted.', $fallback['fallback']['#plain_text']);
  }

}
