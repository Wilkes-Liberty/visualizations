<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Covers sites with configuration and no storage, plus existing drafts.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AttributeTableUpgradeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'layout_discovery',
    'layout_builder',
    'visualizations',
  ];

  /**
   * A site that ran update 10001 gains storage without losing its settings.
   */
  public function testInstallMissingStorage(): void {
    $this->installEntitySchema('user');
    $this->container->get('module_handler')->loadInclude('visualizations', 'install');
    visualizations_update_10001();
    $this->config('visualizations.attribute_table.settings')->set('max_rows', 25)->save();
    $schema = $this->container->get('database')->schema();
    $id = 'visualization_attribute_table';
    $this->assertFalse($schema->tableExists($id));
    visualizations_update_10002();
    $this->assertTrue($schema->tableExists($id));
    $this->assertSame(25, $this->config('visualizations.attribute_table.settings')->get('max_rows'));
    $table = AttributeTable::create([
      'caption' => 'Districts',
      'summary' => 'Park area by district.',
      'columns' => '[]',
      'rows' => '[]',
    ]);
    $table->save();
    visualizations_update_10002();
    $storage = $this->container->get('entity_type.manager')->getStorage($id);
    $saved = $storage->loadUnchanged($table->id());
    $this->assertInstanceOf(AttributeTable::class, $saved);
    $this->assertSame('Districts', $saved->label());
    $this->assertFalse($saved->isPublished());
  }

}
