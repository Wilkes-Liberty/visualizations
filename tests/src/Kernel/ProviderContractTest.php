<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\visualizations\DataProviderInterface;
use Drupal\visualizations_contract_test\Plugin\Block\ContractVisualization;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the third-party provider contract for maps and 3D items.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class ProviderContractTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'media',
    'node',
    'block',
    'layout_discovery',
    'layout_builder',
    'visualizations',
    'visualizations_contract_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
  }

  /**
   * Approved map and model payloads omit scripts, HTML and private paths.
   */
  public function testPublicContract(): void {
    $map = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/modules/visualizations_contract_test/fixtures/map.json'), TRUE);
    $model = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/modules/visualizations_contract_test/fixtures/model.json'), TRUE);
    $this->assertSame('map', $map['kind']);
    $this->assertSame('model', $model['kind']);
    $this->assertSame(['marker.gltf', 'marker.bin'], $model['files']);

    $catalog = $this->container->get('visualizations.catalog');
    $options = $catalog->options();
    $this->assertSame('District trails', $options['Contract visualization']['contract_visualization/districts']);
    $this->assertSame('Survey marker', $options['Contract visualization']['contract_visualization/marker']);

    foreach (['districts' => $map, 'marker' => $model] as $id => $fixture) {
      $block = $this->container->get('plugin.manager.block')->createInstance('contract_visualization', [
        'item' => $id,
        'alternative' => 'Plain summary.',
      ]);
      $this->assertInstanceOf(DataProviderInterface::class, $block);
      $this->assertInstanceOf(ContractVisualization::class, $block);
      $data = $block->publicData();
      $this->assertSame($fixture['kind'], $data['kind']);
      $this->assertSame($fixture['title'], $data['title']);
      $encoded = json_encode($data, JSON_THROW_ON_ERROR);
      $this->assertStringNotContainsString('<script', $encoded);
      $this->assertStringNotContainsString('<iframe', $encoded);
      $this->assertStringNotContainsString('private://', $encoded);
      $this->assertArrayNotHasKey('configuration', $data);
      $settings = $block->getConfiguration();
      $this->assertConfigSchema($this->container->get('config.typed'), 'block.settings.contract_visualization', $settings);
      $this->assertContains('visualizations_contract_test', $block->calculateDependencies()['module']);
    }
  }

  /**
   * Missing providers, withdrawn items and denied accounts stay on fallback.
   */
  public function testMissingDeniedAndLanguage(): void {
    $catalog = $this->container->get('visualizations.catalog');
    $missing = $catalog->render('unknown_provider/missing', 'Keep this alternative.', 'request');
    $this->assertSame('Keep this alternative.', $missing['fallback']['#plain_text']);
    $this->assertSame(0, $missing['#cache']['max-age']);

    $role = Role::create(['id' => 'visitor', 'label' => 'Visitor']);
    $role->grantPermission('access content')->save();
    $visitor = User::create(['name' => 'visitor', 'status' => 1, 'roles' => ['visitor']]);
    $visitor->save();
    $this->container->get('current_user')->setAccount($visitor);

    $build = $catalog->render('contract_visualization/districts', 'Trail summary.', 'immediate');
    $this->assertArrayHasKey('viewer', $build);
    $this->assertContains('visualizations_contract_test', $build['#cache']['tags']);
    $this->assertContains('languages:language_interface', $build['#cache']['contexts']);
    $this->assertContains('user.permissions', $build['#cache']['contexts']);
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->assertStringContainsString('District trails', $html);
    $this->assertStringContainsString('Trail summary.', $html);
    $this->assertStringContainsString('Public domain survey', $html);
    $this->assertStringNotContainsString('<script', $html);
    $this->assertSame(['visualizations_contract_test/viewer'], $build['viewer']['#attached']['library']);

    $model = $catalog->render('contract_visualization/marker', 'A tetrahedron.', 'request');
    $this->assertArrayNotHasKey('#attached', $model['viewer']);
    $modelHtml = (string) $this->container->get('renderer')->renderRoot($model);
    $this->assertStringContainsString('marker.gltf', $modelHtml);
    $this->assertStringContainsString('A tetrahedron.', $modelHtml);

    $this->container->get('state')->set('visualizations_contract_test.withdrawn', ['districts']);
    $this->container->get('module_handler')->resetImplementations();
    $withdrawn = $this->container->get('visualizations.catalog')->render('contract_visualization/districts', 'Trail summary.', 'immediate');
    $this->assertSame('Trail summary.', $withdrawn['fallback']['#plain_text']);
    $this->assertContains('visualizations_contract_test', $withdrawn['#cache']['tags']);

    $denied = User::create(['name' => 'blocked', 'status' => 1]);
    $denied->save();
    $this->container->get('current_user')->setAccount($denied);
    $forbidden = $this->container->get('visualizations.catalog')->render('contract_visualization/marker', 'Hidden model.', 'request');
    $this->assertArrayNotHasKey('viewer', $forbidden);
    $this->assertArrayNotHasKey('fallback', $forbidden);
    $this->assertSame('', trim((string) $this->container->get('renderer')->renderRoot($forbidden)));
  }

  /**
   * The block form stores only typed item and alternative values.
   */
  public function testTypedSettings(): void {
    $plugin = $this->container->get('plugin.manager.block')->createInstance('contract_visualization');
    $state = (new FormState())->setValue('item', 'marker')->setValue('alternative', 'A tetrahedron.');
    $form = $plugin->blockForm([], $state);
    $this->assertSame('Survey marker', $form['item']['#options']['marker']);
    $plugin->blockValidate($form, $state);
    $this->assertSame([], $state->getErrors());
    $plugin->blockSubmit($form, $state);
    $this->assertSame('marker', $plugin->getConfiguration()['item']);
    $this->assertSame([
      'kind' => 'model',
      'title' => 'Survey marker',
      'attribution' => 'Public domain mesh',
      'format' => 'gltf',
      'files' => ['marker.gltf', 'marker.bin'],
    ], $plugin->publicData());
    $invalid = (new FormState())->setValue('item', 'missing')->setValue('alternative', '<p>HTML</p>');
    $plugin->blockValidate($form, $invalid);
    $this->assertArrayHasKey('item', $invalid->getErrors());
    $this->assertArrayHasKey('alternative', $invalid->getErrors());
  }

}
