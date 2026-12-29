<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\Kernel;

use Drupal\arcgis\ShapefilePackage;
use Drupal\clamav\Scanner;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\media\Kernel\MediaKernelTestBase;
use Drupal\upload_guard\PackageInspector;
use Drupal\user\Entity\Role;
use Drupal\visualizations\Entity\AttributeTable;
use Drupal\visualizations_package\Form\ImportForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Drafts an unpublished attribute table from a scanned shapefile preview.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
#[RunTestsInSeparateProcesses]
final class AttributeTableImportTest extends MediaKernelTestBase {

  use ContentModerationTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'visualizations_package',
    'visualizations',
    'models_3d',
    'arcgis',
    'clamav',
    'upload_guard',
    'upload_guard_storage',
    'upload_guard_downloads',
    'content_moderation',
    'workflows',
    'node',
    'text',
    'filter',
    'layout_builder',
    'layout_discovery',
  ];

  /**
   * Isolated private filesystem.
   */
  private string $directory;

  /**
   * {@inheritdoc}
   */
  protected function bootEnvironment(): void {
    parent::bootEnvironment();
    $this->directory = realpath(sys_get_temp_dir()) . '/package-table-' . bin2hex(random_bytes(10));
    mkdir($this->directory, 0700);
    mkdir($this->directory . '/visualization-intake', 0700);
    $this->setSetting('file_private_path', $this->directory);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (isset($this->directory)) {
      $this->container->get('file_system')->deleteRecursive($this->directory);
    }
    parent::tearDown();
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    foreach ([
      ShapefilePackage::class,
      PackageInspector::class,
      Scanner::class,
      \ZipArchive::class,
    ] as $dependency) {
      if (!class_exists($dependency)) {
        self::markTestSkipped('Package integration requires ' . $dependency);
      }
    }
    parent::setUp();
    $this->installSchema('visualizations_package', ['visualizations_package_review']);
    $this->installEntitySchema('visualization_attribute_table');
    $this->installConfig(['visualizations']);
    $this->setSetting('upload_guard', ['maximum_bytes' => 8388608]);
    $this->installEntitySchema('content_moderation_state');
    $this->installConfig(['clamav']);
    $scanner = $this->createMock(Scanner::class);
    $scanner->method('isEnabled')->willReturn(TRUE);
    $scanner->method('allowUncheckedFiles')->willReturn(FALSE);
    $scanner->method('version')->willReturn('ClamAV 1.4/123/' . gmdate('D M j H:i:s Y'));
    $scanner->method('scan')->willReturn(Scanner::FILE_IS_CLEAN);
    $this->container->set('clamav', $scanner);
    $type = $this->createMediaType('file', ['id' => 'visualization_package']);
    $field = $type->getSource()->getSourceFieldDefinition($type);
    $this->assertInstanceOf(FieldConfig::class, $field);
    $storage = $field->getFieldStorageDefinition();
    $this->assertInstanceOf(FieldStorageConfig::class, $storage);
    $storage->setSetting('uri_scheme', 'private')->save();
    $field->setSetting('description_field', TRUE)->setSetting('file_extensions', 'gltf zip')->save();
    $this->addEntityTypeAndBundleToWorkflow($this->createEditorialWorkflow(), 'media', $type->id());
    Role::load(Role::AUTHENTICATED_ID)?->grantPermission('draft visualization attribute tables')->save();
  }

  /**
   * Preview lists DBF fields and saving without a selection creates no table.
   */
  public function testPreviewDoesNotCreateTableWithoutSelection(): void {
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->dataset();
    $form->submitForm($build, $state);
    $this->assertSame('zip', $state->get('preview')['extension'] ?? NULL);
    $this->assertSame(['NAME'], array_column($state->get('preview')['attribute_fields'] ?? [], 'name'));
    $review = $form->buildForm([], $state);
    $this->assertArrayHasKey('attribute_table', $review);
    $state->setValue('name', 'Parks')->setValue('alternative', 'Two parks in the same district.');
    $form->submitForm($build, $state);
    $media = Media::loadMultiple();
    $this->assertCount(1, $media);
    $this->assertFalse(reset($media)->isPublished());
    $this->assertCount(0, AttributeTable::loadMultiple());
  }

  /**
   * Selecting a scanned field saves an unpublished table alongside the package.
   */
  public function testSelectedFieldsSaveUnpublishedTable(): void {
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->dataset();
    $form->submitForm($build, $state);
    $state
      ->setValue('name', 'Parks')
      ->setValue('alternative', 'Two parks in the same district.')
      ->setValue('attribute_columns', ['NAME' => 'NAME'])
      ->setValue('attribute_caption', 'Park names')
      ->setValue('attribute_summary', 'Names from the scanned shapefile attributes.');
    $form->submitForm($build, $state);
    $items = Media::loadMultiple();
    $this->assertCount(1, $items);
    $this->assertFalse(reset($items)->isPublished());
    $tables = AttributeTable::loadMultiple();
    $this->assertCount(1, $tables);
    $table = reset($tables);
    $this->assertFalse($table->isPublished());
    $this->assertSame(['NAME'], array_column($table->getColumns(), 'name'));
    $this->assertSame('Park', $table->getRows()[0]['NAME']);
    $this->assertSame('Park names', $table->getCaption());
  }

  /**
   * Builds the same tiny parks shapefile used by package import tests.
   */
  private function dataset(): FormState {
    $name = 'visualization-intake/' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new \ZipArchive();
    $zip->open($this->directory . '/' . $name, \ZipArchive::CREATE);
    $shape = 1;
    $records = [pack('Ve2', 1, 0.25, 0.25), pack('Ve2', 1, 0.75, 0.75)];
    $shp = $shx = '';
    foreach ($records as $number => $record) {
      $words = intdiv(strlen($record), 2);
      $shx .= pack('N2', intdiv(100 + strlen($shp), 2), $words);
      $shp .= pack('N2', 1 + $number, $words) . $record;
    }
    $header = static fn (string $data): string => pack('N7V2e8', 9994, 0, 0, 0, 0, 0, intdiv(100 + strlen($data), 2), 1000, $shape, 0., 0., 1., 1., 0., 0., 0., 0.) . $data;
    $dbf = pack('C4Vvv', 3, 126, 1, 1, count($records), 65, 5);
    $dbf .= str_repeat("\0", 20) . str_pad('NAME', 11, "\0") . 'C' . str_repeat("\0", 4) . "\x04" . str_repeat("\0", 15) . "\r";
    $dbf .= str_repeat(' Park', count($records)) . "\x1A";
    $zip->addFromString('local/parks.shp', $header($shp));
    $zip->addFromString('local/parks.shx', $header($shx));
    $zip->addFromString('local/parks.dbf', $dbf);
    $zip->addFromString('local/parks.prj', 'GEOGCS["WGS 84",DATUM["WGS_1984",SPHEROID["WGS 84",6378137,298.257223563]],PRIMEM["Greenwich",0],UNIT["degree",0.0174532925199433]]');
    $zip->close();
    $file = File::create(['uri' => 'private://' . $name, 'uid' => $this->user->id()]);
    $file->save();
    return (new FormState())->setValue('archive', [$file->id()]);
  }

}
