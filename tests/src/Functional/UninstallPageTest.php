<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\media\Entity\Media;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Opening the uninstall page must preserve the library and its fields.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class UninstallPageTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'visualizations'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Builds the actual uninstall screen twice without submitting anything.
   */
  public function testUninstallPageIsReadOnly(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer modules',
    ]));
    $type = $this->createMediaType('visualization', ['id' => 'chart', 'label' => 'Chart']);
    $field = $type->getSource()->getConfiguration()['source_field'];
    $item = Media::create([
      'bundle' => 'chart',
      'name' => 'Parks',
      $field => ['value' => 'example/parks', 'alternative' => 'Park area by district.'],
    ]);
    $item->save();
    $table = AttributeTable::create([
      'caption' => 'Districts',
      'summary' => 'Park area by district.',
      'columns' => '[]',
      'rows' => '[]',
    ]);
    $table->save();
    $ids = [
      'media_type' => $type->id(),
      'media' => $item->id(),
      'field_config' => 'media.chart.' . $field,
      'field_storage_config' => 'media.' . $field,
      'visualization_attribute_table' => $table->id(),
    ];

    foreach ([1, 2] as $visit) {
      $this->drupalGet('admin/modules/uninstall');
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->elementExists('css', 'input[name="uninstall[visualizations]"][disabled]');
      foreach ($ids as $entity_type => $id) {
        $storage = $this->container->get('entity_type.manager')->getStorage($entity_type);
        $this->assertNotNull($storage->loadUnchanged($id), "Lost $entity_type on visit $visit.");
      }
    }
  }

}
