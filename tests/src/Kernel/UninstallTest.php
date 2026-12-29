<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Tests\media\Kernel\MediaKernelTestBase;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Uninstalls Visualizations while a Visualization field is in use.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class UninstallTest extends MediaKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'visualizations',
    'block',
    'node',
    'text',
    'filter',
    'layout_builder',
    'layout_discovery',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('visualization_attribute_table');
  }

  /**
   * Removes Visualization fields so pm:uninstall can finish.
   */
  public function testUninstallWithVisualizationField(): void {
    $this->createMediaType('visualization', ['id' => 'chart', 'label' => 'Chart']);
    $this->assertNotEmpty(
      $this->container->get('entity_type.manager')
        ->getStorage('field_storage_config')
        ->loadByProperties(['module' => 'visualizations']),
    );
    AttributeTable::create([
      'caption' => 'Parks',
      'summary' => 'One row per park.',
      'columns' => '[]',
      'rows' => '[]',
    ])->save();
    $this->assertTrue(
      $this->container->get('entity_type.manager')
        ->getStorage('visualization_attribute_table')
        ->hasData(),
    );
    $this->container->get('module_installer')->uninstall(['visualizations']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('visualizations'));
  }

}
