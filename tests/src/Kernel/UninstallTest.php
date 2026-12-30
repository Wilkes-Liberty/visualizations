<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorException;
use Drupal\Core\Field\FieldPurger;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\Tests\media\Kernel\MediaKernelTestBase;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks that uninstalling Visualizations never deletes content on its own.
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
   * Keeps content when Drupal checks whether the module can be uninstalled.
   *
   * Drupal runs the same check each time it builds the uninstall page.
   */
  public function testUninstallCheckKeepsContent(): void {
    $type = $this->createMediaType('visualization', ['id' => 'chart', 'label' => 'Chart']);
    $media = Media::create([
      'bundle' => 'chart',
      'name' => 'Parks',
      'uid' => 0,
    ]);
    $media->save();
    $table = AttributeTable::create([
      'caption' => 'Parks',
      'summary' => 'One row per park.',
      'columns' => '[]',
      'rows' => '[]',
    ]);
    $table->save();

    $installer = $this->container->get('module_installer');
    $reasons = $installer->validateUninstall(['visualizations']);
    $this->assertNotEmpty($reasons['visualizations']);
    $this->assertInstanceOf(Media::class, $this->reload($media));
    $this->assertInstanceOf(AttributeTable::class, $this->reload($table));
    $this->assertInstanceOf(MediaType::class, $this->reload($type));

    try {
      $installer->uninstall(['visualizations']);
      $this->fail('The module was uninstalled while its content exists.');
    }
    catch (ModuleUninstallValidatorException) {
      $this->assertInstanceOf(Media::class, $this->reload($media));
    }
  }

  /**
   * Uninstalls after an administrator removes the content and media type.
   */
  public function testUninstallAfterContentIsRemoved(): void {
    $type = $this->createMediaType('visualization', ['id' => 'chart', 'label' => 'Chart']);
    $storages = $this->container->get('entity_type.manager')
      ->getStorage('field_storage_config');
    $type->delete();
    foreach ($storages->loadByProperties(['module' => 'visualizations']) as $storage) {
      $storage->delete();
    }
    if (class_exists(FieldPurger::class)) {
      $this->container->get(FieldPurger::class)->purgeBatch(50);
    }
    else {
      // On earlier versions the Field module purges deleted fields on cron.
      $this->container->get('module_handler')->invoke('field', 'cron');
    }

    $installer = $this->container->get('module_installer');
    $this->assertSame([], $installer->validateUninstall(['visualizations']));
    $installer->uninstall(['visualizations']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('visualizations'));
  }

  /**
   * Loads an entity again without the static cache.
   */
  private function reload(EntityInterface $entity): ?EntityInterface {
    return $this->container->get('entity_type.manager')
      ->getStorage($entity->getEntityTypeId())
      ->loadUnchanged($entity->id());
  }

}
