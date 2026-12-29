<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\media\Kernel\MediaKernelTestBase;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Uninstalls Visualizations after a Visualization Media type exists.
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
   * Creating a Visualization Media type does not block uninstall.
   */
  public function testUninstallRemovesSourceField(): void {
    $type = $this->createMediaType('visualization', ['id' => 'chart']);
    $field = $type->getSource()->getConfiguration()['source_field'];
    $this->assertSame('field_media_visualization', $field);
    $this->assertNotNull(FieldStorageConfig::loadByName('media', $field));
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
    $this->assertTrue($this->container->get('module_installer')->uninstall([
      'visualizations',
    ]));
    $this->assertFalse($this->container->get('module_handler')->moduleExists('visualizations'));
    $this->assertNull(FieldStorageConfig::loadByName('media', $field));
  }

}
