<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\upload_guard\PackageInspector;
use Drupal\arcgis\ShapefilePackage;
use Drupal\models_3d\GltfPackage;
use Drupal\clamav\Scanner;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\system\FileDownloadController;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\media\Kernel\MediaKernelTestBase;
use Drupal\upload_guard_downloads\PrivateDelivery;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\visualizations_package\Form\ImportForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Confirms that inspection alone never publishes a file or creates Media.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
#[RunTestsInSeparateProcesses]
final class ImportTest extends MediaKernelTestBase {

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
    $this->directory = realpath(sys_get_temp_dir()) . '/package-' . bin2hex(random_bytes(10));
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
    // Core also discovers this optional suite on standalone installations.
    foreach ([
      GltfPackage::class,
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
    $this->setSetting('upload_guard', ['maximum_bytes' => 8388608]);
    $this->installEntitySchema('content_moderation_state');
    $this->installConfig(['clamav']);
    $scanner = $this->createMock(Scanner::class);
    $scanner->method('isEnabled')->willReturn(TRUE);
    $scanner->method('allowUncheckedFiles')->willReturn(FALSE);
    $scanner->method('version')->willReturn('ClamAV 1.4/123/' . gmdate('D M j H:i:s Y'));
    $scanner->method('scan')->willReturnCallback(function (): int {
      $this->scanCount++;
      if ($this->onScan) {
        ($this->onScan)();
      }
      return Scanner::FILE_IS_CLEAN;
    });
    $this->container->set('clamav', $scanner);
    $type = $this->createMediaType('file', ['id' => 'visualization_package']);
    $field = $type->getSource()->getSourceFieldDefinition($type);
    $this->assertInstanceOf(FieldConfig::class, $field);
    $storage = $field->getFieldStorageDefinition();
    $this->assertInstanceOf(FieldStorageConfig::class, $storage);
    $storage->setSetting('uri_scheme', 'private')->save();
    $field->setSetting('description_field', TRUE)->setSetting('file_extensions', 'gltf zip')->save();
    $this->addEntityTypeAndBundleToWorkflow($this->createEditorialWorkflow(), 'media', $type->id());
    $this->fieldName = $field->getName();
  }

  /**
   * The source field on the dedicated file-backed Media type.
   */
  private string $fieldName;

  /**
   * Counts clean scanner responses including the final confirmation pass.
   */
  private int $scanCount = 0;

  /**
   * An optional concurrent change during confirmation.
   */
  private ?\Closure $onScan = NULL;

  /**
   * Checks storage after a preview or cancellation.
   */
  private function assertNoMedia(): void {
    $this->assertCount(0, Media::loadMultiple());
  }

  /**
   * Managed file uploads must not warn when the intake directory is missing.
   */
  public function testIntakePreparedWithoutPhpWarning(): void {
    $intake = $this->directory . '/visualization-intake';
    $this->container->get('file_system')->deleteRecursive($intake);
    $this->assertDirectoryDoesNotExist($intake);

    $warnings = [];
    $prepared = FALSE;
    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
      if ($severity === E_WARNING) {
        $warnings[] = $message;
      }
      return TRUE;
    });
    try {
      $form = ImportForm::create($this->container);
      $build = $form->buildForm([], new FormState());
      $this->assertArrayHasKey('archive', $build);
      $this->assertDirectoryExists($intake);
      $destination = $build['archive']['#upload_location'];
      $this->assertIsString($destination);
      $prepared = $this->container->get('file_system')->prepareDirectory($destination, FileSystemInterface::CREATE_DIRECTORY);
    }
    finally {
      restore_error_handler();
    }

    $this->assertTrue($prepared);
    $this->assertSame([], $warnings);
  }

  /**
   * Verifies two-phase model creation and cleanup.
   */
  public function testDraft(): void {
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->upload();
    $form->submitForm($build, $state);
    $this->assertSame('gltf', $state->get('preview')['extension'] ?? NULL);
    $this->assertArrayNotHasKey('data', $state->get('preview'));
    $this->assertNoMedia();
    // Drupal caches a form object between preview and confirmation.
    $form = unserialize(serialize($form), ['allowed_classes' => [ImportForm::class]]);
    $review = $form->buildForm([], $state);
    $this->assertArrayHasKey('alternative', $review);
    $deadline = $state->get('preview')['expires'];
    $this->assertStringContainsString($this->container->get('date.formatter')->format($deadline, 'custom', 'Y-m-d H:i:s T'), (string) $review['deadline']['#markup']);
    $state->setValue('name', 'Single triangle')->setValue('alternative', 'A flat triangular surface.');
    $form->submitForm($build, $state);
    $items = Media::loadMultiple();
    $this->assertCount(1, $items);
    $media = reset($items);
    $this->assertFalse($media->isPublished());
    $this->assertSame('draft', $media->moderation_state->value);
    $file = $media->get($this->fieldName)->entity;
    $this->assertInstanceOf(File::class, $file);
    $this->assertStringStartsWith('private://visualization-packages/', $file->getFileUri());
    $this->assertNotEmpty($this->container->get('file.usage')->listUsage($file));
    $form->submitForm($build, $state);
    $this->assertCount(1, Media::loadMultiple());
    $second = $this->upload()->setValue('target', $media->id());
    $form->submitForm($build, $second);
    $this->assertNotEmpty($second->get('preview'));
    $media->setNewRevision(TRUE);
    $media->setName('Concurrent change')->save();
    $second->setValue('name', 'Stale edit')->setValue('alternative', 'A flat triangular surface.');
    $form->submitForm($build, $second);
    $this->assertSame('Concurrent change', Media::load($media->id())->label());
    $this->assertNull(File::load($second->getValue('archive')[0]));
    $expired = $this->upload();
    $form->submitForm($build, $expired);
    $expired->set('preview', ['expires' => 1] + $expired->get('preview'));
    $form->submitForm($build, $expired);
    $this->assertNull(File::load($expired->getValue('archive')[0]));
    $this->assertCount(1, Media::loadMultiple());
    $cancel = $this->upload();
    $form->submitForm($build, $cancel);
    $form->cancel($build, $cancel);
    $this->assertNull(File::load($cancel->getValue('archive')[0]));
    $this->assertSame(-1, visualizations_package_file_download('private://visualization-intake/test.zip'));
    $this->assertNull(visualizations_package_file_download($file->getFileUri()));
    $digest = \Drupal::request()->attributes->get('_upload_guard_expected_sha256');
    $this->assertSame(hash_file('sha256', $file->getFileUri()), $digest);
    $other = $this->container->get('file.repository')->writeData('{}', 'private://ordinary.gltf');
    $media->set($this->fieldName, ['target_id' => $other->id(), 'description' => 'An unreviewed replacement.']);
    $this->expectException(EntityStorageException::class);
    $media->save();
  }

  /**
   * A confirmation that expires during reinspection must leave no output.
   */
  public function testExpiresDuringScan(): void {
    $clock = $this->createMock(TimeInterface::class);
    $now = time();
    $clock->method('getRequestTime')->willReturn($now);
    $deadline = PHP_INT_MAX;
    $clock->method('getCurrentTime')->willReturnCallback(function () use ($now, &$deadline): int {
      return $this->scanCount >= $deadline ? $now + 900 : $now;
    });
    $this->container->set('datetime.time', $clock);
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->upload();
    $form->submitForm($build, $state);
    $this->assertNotEmpty($state->get('preview'));
    $deadline = $this->scanCount + 1;
    $state->setValue('name', 'Triangle')->setValue('alternative', 'A flat triangular surface.');
    $form->submitForm($build, $state);
    $this->assertGreaterThanOrEqual($deadline, $this->scanCount);
    $this->assertNoMedia();
    $this->assertNull(File::load($state->getValue('archive')[0]));
    $this->assertSame([], File::loadMultiple());
  }

  /**
   * A suspended editor cannot finish a review with a cached session.
   */
  public function testSuspendedDuringScan(): void {
    $role = Role::create(['id' => 'author', 'label' => 'Author']);
    $role->grantPermission('import visualization packages')
      ->grantPermission('create visualization_package media')
      ->grantPermission('use editorial transition create_new_draft')
      ->grantPermission('access content')
      ->save();
    $this->user = User::create(['name' => 'author', 'status' => 1, 'roles' => ['author']]);
    $this->user->save();
    $this->container->get('current_user')->setAccount($this->user);
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->upload();
    $form->submitForm($build, $state);
    $this->assertNotEmpty($state->get('preview'));
    $this->onScan = function (): void {
      $this->onScan = NULL;
      // Simulate a reviewer blocking the account in a second session.
      $storage = $this->container->get('entity_type.manager')->getStorage('user');
      $storage->loadUnchanged($this->user->id())->block()->save();
    };
    $state->setValue('name', 'Triangle')->setValue('alternative', 'One right triangle.');
    $form->submitForm($build, $state);
    $this->assertNull($this->onScan);
    $this->assertTrue($this->user->isActive());
    $storage = $this->container->get('entity_type.manager')->getStorage('user');
    $this->assertFalse($storage->loadUnchanged($this->user->id())->isActive());
    $this->assertNoMedia();
    $this->assertSame([], File::loadMultiple());
  }

  /**
   * Removing the import permission during confirmation leaves no draft.
   */
  public function testRevokedGrantDuringScan(): void {
    $role = Role::create(['id' => 'author', 'label' => 'Author']);
    $role->grantPermission('import visualization packages')
      ->grantPermission('create visualization_package media')
      ->grantPermission('use editorial transition create_new_draft')
      ->grantPermission('access content')
      ->save();
    $this->user = User::create(['name' => 'author', 'status' => 1, 'roles' => ['author']]);
    $this->user->save();
    $this->container->get('current_user')->setAccount($this->user);
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->upload();
    $form->submitForm($build, $state);
    $this->assertNotEmpty($state->get('preview'));
    $this->onScan = function () use ($role): void {
      $this->onScan = NULL;
      $role->revokePermission('import visualization packages')->save();
    };
    $state->setValue('name', 'Triangle')->setValue('alternative', 'One right triangle.');
    $form->submitForm($build, $state);
    $this->assertNull($this->onScan);
    $storage = $this->container->get('entity_type.manager')->getStorage('user');
    $this->assertFalse($storage->loadUnchanged($this->user->id())->hasPermission('import visualization packages'));
    $this->assertNoMedia();
    $this->assertSame([], File::loadMultiple());
  }

  /**
   * A real four MiB archive is queued and rescanned to save an author draft.
   */
  public function testLargePreview(): void {
    $queue = $this->container->get('visualizations_package.inspections');
    $form = ImportForm::create($this->container);
    $build = [];
    $upload = $this->upload(TRUE);
    $fid = $upload->getValue('archive')[0];
    $this->assertGreaterThan(4194304, File::load($fid)->getSize());
    $form->submitForm($build, $upload);
    $this->assertNull($upload->get('preview'));
    $pending = $queue->status();
    $this->assertSame('pending', $pending['state']);
    $this->assertArrayNotHasKey('digest', $pending['details']);
    $form->submitForm($build, $upload);
    $this->assertSame($pending, $queue->status());
    $this->assertNotNull(File::load($fid));
    $this->assertArrayHasKey('refresh', $this->container->get('form_builder')->getForm(ImportForm::class)['actions']);

    Role::create(['id' => 'reviewer', 'label' => 'Reviewer'])
      ->grantPermission('import visualization packages')->save();
    $other = User::create(['name' => 'another', 'status' => 1, 'roles' => ['reviewer']]);
    $other->save();
    $account = $this->container->get('current_user');
    $account->setAccount($other);
    $this->assertTrue($other->hasPermission('import visualization packages'));
    $this->assertNull($queue->status());
    $this->assertArrayHasKey('archive', $form->buildForm([], new FormState()));
    visualizations_package_cron();
    $this->assertNull($queue->status());
    $this->assertNoMedia();
    $account->setAccount($this->user);
    $ready = $queue->status();
    $this->assertSame('ready', $ready['state']);
    $this->assertArrayNotHasKey('data', $ready['details']);
    $this->assertSame(hash_file('sha256', File::load($fid)->getFileUri()), $ready['details']['digest']);
    visualizations_package_cron();
    $this->assertSame($ready, $queue->status());

    $state = new FormState();
    $review = $form->buildForm([], $state);
    $this->assertArrayHasKey('alternative', $review);
    $this->assertStringContainsString($this->container->get('date.formatter')->format($ready['expires'], 'custom', 'Y-m-d H:i:s T'), (string) $review['deadline']['#markup']);
    $state->setValue('name', 'Large model')->setValue('alternative', 'Overlaid triangles.');
    $state->setUserInput(['ticket' => 'stale']);
    $form->submitForm($build, $state);
    $this->assertNoMedia();
    $this->assertSame($ready, $queue->status());
    $state->setUserInput(['ticket' => $review['ticket']['#default_value']]);
    $scans = $this->scanCount;
    $form->submitForm($build, $state);
    $this->assertGreaterThanOrEqual($scans + 3, $this->scanCount);
    $this->assertNull($queue->status());
    $this->assertNull(File::load($fid));
    $items = Media::loadMultiple();
    $this->assertCount(1, $items);
    $this->assertFalse(reset($items)->isPublished());
  }

  /**
   * Tests cancellation, expiry, worker failures and changed bytes.
   */
  public function testQueueCleanup(): void {
    $this->setSetting('visualizations_package_background_bytes', 1);
    $queue = $this->container->get('visualizations_package.inspections');
    $form = ImportForm::create($this->container);
    $build = [];
    foreach (['cancel', 'expired', 'failed', 'changed', 'ready_expired'] as $scenario) {
      $upload = $this->dataset(FALSE);
      $fid = $upload->getValue('archive')[0];
      $file = File::load($fid);
      $form->submitForm($build, $upload);
      $this->assertSame('pending', $queue->status()['state']);
      $state = new FormState();
      if ($scenario === 'cancel') {
        $form->buildForm([], $state);
        $state->setUserInput(['ticket' => 'another']);
        $form->cancel($build, $state);
        $this->assertNotNull(File::load($fid));
        $state->setUserInput(['ticket' => $queue->status()['token']]);
        $form->cancel($build, $state);
        visualizations_package_cron();
      }
      elseif (str_ends_with($scenario, 'expired')) {
        if ($scenario === 'ready_expired') {
          visualizations_package_cron();
          $this->assertSame('ready', $queue->status()['state']);
        }
        $this->container->get('database')->update('visualizations_package_review')
          ->fields(['expires' => 1])->condition('fid', $fid)->execute();
        $this->assertSame('expired', $queue->status()['state']);
        visualizations_package_cron();
      }
      elseif ($scenario === 'failed') {
        file_put_contents($file->getFileUri(), 'bad');
        visualizations_package_cron();
        $this->assertSame('failed', $queue->status()['state']);
        $this->assertNull(File::load($fid));
        $form->buildForm([], $state);
        $state->setUserInput(['ticket' => $queue->status()['token']]);
        $form->cancel($build, $state);
      }
      else {
        visualizations_package_cron();
        $this->assertSame('ready', $queue->status()['state']);
        $form->buildForm([], $state);
        $state->setUserInput(['ticket' => $queue->status()['token']]);
        $state->setValue('name', 'Changed')->setValue('alternative', 'Two parks.');
        file_put_contents($file->getFileUri(), str_repeat('x', $file->getSize()));
        $form->submitForm($build, $state);
      }
      $this->assertNull($queue->status(), $scenario);
      $this->assertNull(File::load($fid), $scenario);
      $this->assertFileDoesNotExist($this->directory . '/visualization-intake/' . $file->getFilename());
      $this->assertNoMedia();
    }
  }

  /**
   * Verifies the per-run bound and refuses a suspended importer.
   */
  public function testQueueBoundaries(): void {
    $queue = $this->container->get('visualizations_package.inspections');
    $account = $this->container->get('current_user');
    Role::create(['id' => 'importer', 'label' => 'Importer'])
      ->grantPermission('import visualization packages')->save();
    $owners = [];
    $files = [];
    for ($i = 0; $i < 3; $i++) {
      $this->user = User::create(['name' => 'importer' . $i, 'status' => 1, 'roles' => ['importer']]);
      $this->user->save();
      $owners[] = $this->user;
      $account->setAccount($this->user);
      $fid = $this->dataset(FALSE)->getValue('archive')[0];
      $files[] = $fid;
      $queue->enqueue(File::load($fid), 0, 0);
    }
    $owners[0]->block()->save();
    visualizations_package_cron();
    $this->assertNull(File::load($files[0]));
    $this->assertSame('pending', $queue->status()['state']);
    $account->setAccount($owners[1]);
    $this->assertSame('ready', $queue->status()['state']);
    visualizations_package_cron();
    $account->setAccount($owners[2]);
    $this->assertSame('ready', $queue->status()['state']);
    $this->assertNoMedia();
  }

  /**
   * Creates a managed ZIP with a separate triangle buffer.
   */
  private function upload(bool $large = FALSE): FormState {
    $name = 'visualization-intake/' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new \ZipArchive();
    $zip->open($this->directory . '/' . $name, \ZipArchive::CREATE);
    $count = $large ? 116509 : 1;
    $zip->addFromString('mesh.bin', str_repeat(pack('g9', 0, 0, 0, 1, 0, 0, 0, 1, 0), $count));
    $zip->setCompressionName('mesh.bin', \ZipArchive::CM_STORE);
    $zip->addFromString('model.gltf', json_encode([
      'asset' => ['version' => '2.0'],
      'buffers' => [['uri' => 'mesh.bin', 'byteLength' => 36 * $count]],
      'bufferViews' => [['buffer' => 0, 'byteLength' => 36 * $count]],
      'accessors' => [
        [
          'bufferView' => 0,
          'componentType' => 5126,
          'type' => 'VEC3',
          'count' => 3 * $count,
          'min' => [0, 0, 0],
          'max' => [1, 1, 0],
        ],
      ],
      'meshes' => [['primitives' => [['attributes' => ['POSITION' => 0]]]]],
      'nodes' => [['mesh' => 0]],
      'scenes' => [['nodes' => [0]]],
    ]));
    $zip->close();
    $file = File::create(['uri' => 'private://' . $name, 'uid' => $this->user->id()]);
    $file->save();
    return (new FormState())->setValue('archive', [$file->id()]);
  }

  /**
   * Tests authoring, publication, restricted downloads and revision rollback.
   */
  public function testDatasetRevision(): void {
    $admin = $this->user;
    $role = Role::create(['id' => 'creator', 'label' => 'Creator']);
    $permissions = [
      'access content',
      'import visualization packages',
      'create visualization_package media',
      'edit own visualization_package media',
      'view own unpublished media',
      'view media',
      'use editorial transition create_new_draft',
    ];
    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
    $this->user = User::create(['name' => 'creator', 'status' => 1, 'roles' => ['creator']]);
    $this->user->save();
    $observer = User::create(['name' => 'observer', 'status' => 1, 'roles' => ['creator']]);
    $observer->save();
    $account = $this->container->get('current_user');
    $account->setAccount($this->user);
    $this->assertFalse($account->hasPermission('administer media'));
    $form = ImportForm::create($this->container);
    $build = [];
    $state = $this->dataset(FALSE);
    $form->submitForm($build, $state);
    $this->assertSame('zip', $state->get('preview')['extension'] ?? NULL);
    $this->assertSame('WGS 84', $state->get('preview')['crs']);
    $this->assertSame(2, $state->get('preview')['features']);
    $digest = $state->get('preview')['digest'];
    $state->setValue('name', 'Parks')->setValue('alternative', 'Two parks in the same district.');
    $form->submitForm($build, $state);
    $items = Media::loadMultiple();
    $this->assertCount(1, $items);
    $media = reset($items);
    $original = $media->get($this->fieldName)->entity;
    $this->assertInstanceOf(File::class, $original);
    $this->assertFalse($media->isPublished());
    $this->assertSame($digest, hash_file('sha256', $original->getFileUri()));
    $account->setAccount($admin);
    $media->setNewRevision(TRUE);
    $media->set('moderation_state', 'published');
    $media->save();
    $this->assertTrue($media->isPublished());
    $account->setAccount($this->user);

    // A second import adds a code page and creates a new pending revision.
    $state = $this->dataset(TRUE)->setValue('target', $media->id());
    $form->submitForm($build, $state);
    $this->assertCount(5, $state->get('preview')['names'] ?? []);
    $state->setValue('name', 'Updated parks')->setValue('alternative', 'Two parks with UTF-8 names.');
    $form->submitForm($build, $state);
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $current = $storage->loadUnchanged($media->id());
    $latest = $storage->loadRevision($storage->getLatestRevisionId($media->id()));
    $this->assertInstanceOf(Media::class, $latest);
    $replacement = $latest->get($this->fieldName)->entity;
    $this->assertInstanceOf(File::class, $replacement);
    $this->assertTrue($current->isPublished());
    $this->assertSame($original->id(), $current->get($this->fieldName)->target_id);
    $this->assertFalse($latest->isPublished());
    $this->assertSame('Updated parks', $latest->label());
    $this->assertNotEquals($original->id(), $replacement->id());
    $this->assertNotEmpty($this->container->get('file.usage')->listUsage($original));
    $this->assertNotEmpty($this->container->get('file.usage')->listUsage($replacement));

    // Ordinary update rights do not permit overwriting a pending revision.
    $this->assertTrue($latest->access('update'));
    $this->assertFalse($latest->access('view revision'));
    $followup = $this->dataset(FALSE)->setValue('target', $media->id());
    $form->submitForm($build, $followup);
    $this->assertNull($followup->get('preview'));
    $this->assertNull(File::load($followup->getValue('archive')[0]));
    $this->resetAccess();
    $validator = $this->container->get('visualizations_package.uninstall_validator');
    $this->assertEmpty($validator->validate('media'));
    $this->assertNotEmpty($validator->validate('visualizations_package'));
    $this->assertTrue($original->access('download', $observer));
    $this->assertFalse($replacement->access('download', $observer));

    // Publishing and reverting change access to the corresponding bytes.
    $account->setAccount($admin);
    $latest->setNewRevision(TRUE);
    $latest->set('moderation_state', 'published');
    $latest->save();
    $this->resetAccess();
    $this->assertFalse($original->access('download', $observer));
    $this->assertTrue($replacement->access('download', $observer));
    $revert = $storage->loadRevision($media->getRevisionId());
    $this->assertInstanceOf(Media::class, $revert);
    $revert->setNewRevision(TRUE);
    $revert->set('moderation_state', 'published');
    $revert->save();
    $this->resetAccess();
    $this->assertTrue($original->access('download', $observer));
    $this->assertFalse($replacement->access('download', $observer));
    $this->assertSame($original->id(), $storage->loadUnchanged($media->id())->get($this->fieldName)->target_id);

    // Even a clean object cannot inherit a different file's review.
    $account->setAccount($observer);
    $request = \Drupal::request();
    $request->attributes->set('_route', 'system.private_file_download');
    $uri = $original->getFileUri();
    $request->query->set('file', substr($uri, strlen('private://')));
    $controller = new FileDownloadController($this->container->get('stream_wrapper_manager'));
    $delivery = $this->container->get(PrivateDelivery::class);
    foreach ([200, 503] as $status) {
      if ($status === 503) {
        file_put_contents($uri, file_get_contents($replacement->getFileUri()));
      }
      $event = new ResponseEvent($this->container->get('http_kernel'), $request, HttpKernelInterface::MAIN_REQUEST, $controller->download($request));
      $delivery->check($event);
      $this->assertSame($status, $event->getResponse()->getStatusCode());
    }
  }

  /**
   * Simulates separate download requests across core versions.
   */
  private function resetAccess(): void {
    if (class_exists('Drupal\file\FileReferenceResolver')) {
      $this->container->get('cache.memory')->invalidateTags(['file_references']);
    }
    else {
      drupal_static_reset('file_get_file_references');
    }
    foreach (['file', 'media'] as $type) {
      $this->container->get('entity_type.manager')->getAccessControlHandler($type)->resetCache();
    }
  }

  /**
   * Builds a tiny point shapefile with a single dBASE character field.
   */
  private function dataset(bool $cpg): FormState {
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

    // A dBASE III table with one character field, and one row per shape.
    $dbf = pack('C4Vvv', 3, 126, 1, 1, count($records), 65, 5);
    $dbf .= str_repeat("\0", 20) . str_pad('NAME', 11, "\0") . 'C' . str_repeat("\0", 4) . "\x04" . str_repeat("\0", 15) . "\r";
    $dbf .= str_repeat(' Park', count($records)) . "\x1A";

    $zip->addFromString('local/parks.shp', $header($shp));
    $zip->addFromString('local/parks.shx', $header($shx));
    $zip->addFromString('local/parks.dbf', $dbf);
    $zip->addFromString('local/parks.prj', 'GEOGCS["WGS 84",DATUM["WGS_1984",SPHEROID["WGS 84",6378137,298.257223563]],PRIMEM["Greenwich",0],UNIT["degree",0.0174532925199433]]');
    if ($cpg) {
      $zip->addFromString('local/parks.cpg', 'UTF-8');
    }
    $zip->close();
    $file = File::create(['uri' => 'private://' . $name, 'uid' => $this->user->id()]);
    $file->save();
    return (new FormState())->setValue('archive', [$file->id()]);
  }

}
