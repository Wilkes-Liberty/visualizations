<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_app\Functional;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Entity\EntityReferenceSelection\SelectionInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\media_library\Form\FileUploadForm;
use Drupal\media_library\MediaLibraryState;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\user\Entity\Role;
use Drupal\visualizations_app\AppMedia;
use Drupal\visualizations_app\ReadAccess;
use Drupal\visualizations_app\Review;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Exercises Media access, authoring and reusable application placements.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AppPlacementTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'visualizations_app_access_test', 'page_cache'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Keeps the private ZIP outside the test site's document root.
   */
  protected function prepareEnvironment(): void {
    parent::prepareEnvironment();
    $this->privateFilesDirectory = sys_get_temp_dir() . '/application-' . bin2hex(random_bytes(12));
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (is_dir($this->privateFilesDirectory)) {
      $this->container->get('file_system')->deleteRecursive($this->privateFilesDirectory);
    }
    parent::tearDown();
  }

  /**
   * Ensures the library shows names and directs uploads to the review form.
   */
  public function testLibrary(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('media_library'));
    $this->container->get('module_installer')->install(['media_library']);
    $this->resetAll();
    $storage = $this->config('field.storage.media.field_app_zip');
    $this->assertSame('private', $storage->get('settings.uri_scheme'));
    $display = $this->config('core.entity_view_display.media.visualizations_app.media_library');
    $this->assertSame('image', $display->get('content.thumbnail.type'));
    $this->assertNull($display->get('content.field_app_zip'));
    $default = $this->config('core.entity_view_display.media.visualizations_app.default');
    $this->assertSame('visualizations_app', $default->get('content.field_app_zip.type'));
    foreach (['default', 'media_library'] as $mode) {
      $form = $this->config('core.entity_form_display.media.visualizations_app.' . $mode);
      foreach (['entry', 'script', 'mount', 'digest'] as $internal) {
        $this->assertNull($form->get('content.field_app_' . $internal));
      }
    }
    $input = ['upload' => ['#type' => 'managed_file'], 'current_selection' => ['#type' => 'hidden']];
    foreach (['document', 'visualizations_app'] as $type) {
      $state = MediaLibraryState::create('media_library.opener.field_widget', [$type], $type, 1);
      $form = $input;
      AppMedia::restrictLibrary($form, (new FormState())->set('media_library_state', $state));
      if ($type === 'document') {
        $this->assertSame($input, $form);
      }
      else {
        $this->assertArrayNotHasKey('upload', $form);
        $this->assertArrayHasKey('current_selection', $form);
        $this->assertArrayHasKey('notice', $form);
        $form_state = (new FormState())->set('media_library_state', $state);
        $modal = $this->container->get('form_builder')->buildForm(FileUploadForm::class, $form_state);
        $this->assertArrayNotHasKey('container', $modal);
        $this->assertArrayHasKey('notice', $modal);
      }
    }
  }

  /**
   * Protects drafts and shared fields without removing unrelated Media.
   */
  public function testUninstall(): void {
    $this->createMediaType('file', ['id' => 'document']);
    $document = Media::create(['bundle' => 'document', 'name' => 'Visitor information']);
    $this->assertTrue($document->isPublished());
    $this->assertFalse(Media::create(['bundle' => 'visualizations_app'])->isPublished());
    $document->save();
    $installer = $this->container->get('module_installer');
    $reasons = $installer->validateUninstall(['visualizations_app']);
    $this->assertSame([], $reasons);
    $application = $this->application();
    $editor = $this->drupalCreateUser(['create media', 'view media', 'update any media']);
    $handler = $this->container->get('entity_type.manager')->getAccessControlHandler('media');
    $this->assertTrue($handler->createAccess('document', $editor));
    $this->assertTrue($document->access('update', $editor));
    $this->assertFalse($handler->createAccess('visualizations_app', $editor));
    $this->assertFalse($application->access('update', $editor));
    $application->setUnpublished()->save();
    $reasons = $installer->validateUninstall(['visualizations_app']);
    $this->assertUninstallReason($reasons, 'including drafts');
    $archive = $application->get('field_app_zip')->entity;
    $this->assertInstanceOf(FileInterface::class, $archive);
    $application->delete();
    $field = FieldConfig::create([
      'field_storage' => FieldStorageConfig::loadByName('media', 'field_app_summary'),
      'bundle' => 'document',
      'label' => 'Description',
    ]);
    $field->save();
    $reasons = $installer->validateUninstall(['visualizations_app']);
    $this->assertUninstallReason($reasons, 'other Media types');
    $field->delete();
    $reasons = $installer->validateUninstall(['visualizations_app']);
    $this->assertSame([], $reasons);
    $this->assertTrue($installer->uninstall(['visualizations_app']));
    $this->resetAll();
    $this->assertNotNull(Media::load($document->id()));
    $this->assertNotNull(File::load($archive->id()));
    $this->assertFileExists((string) $archive->getFileUri());
    $this->assertNull(MediaType::load('visualizations_app'));
    $this->assertFalse($this->container->get('module_handler')->moduleExists('visualizations_app'));
    foreach (AppMedia::PACKAGE_FIELDS as $name) {
      $this->assertNull(FieldStorageConfig::loadByName('media', $name));
    }
    // Also cover an existing Media Library site adding applications later.
    $this->container->get('module_installer')->install(['media_library']);
    $this->resetAll();
    $this->container->get('module_installer')->install(['visualizations_app']);
    $this->resetAll();
    $display = $this->config('core.entity_view_display.media.visualizations_app.media_library');
    $this->assertSame('image', $display->get('content.thumbnail.type'));
    $this->assertTrue($display->get('hidden.field_app_zip'));
    $this->assertNotNull(Media::load($document->id()));
  }

  /**
   * Checks the explanation shown on the Drupal uninstall page.
   */
  private function assertUninstallReason(array $reasons, string $text): void {
    $this->assertArrayHasKey('visualizations_app', $reasons);
    $this->assertStringContainsString($text, implode(' ', $reasons['visualizations_app']));
  }

  /**
   * Confirms that denied metadata also hides the block and its autocomplete.
   */
  public function testAccess(): void {
    Role::load('anonymous')->revokePermission('view media')->save();
    $media = $this->application(TRUE);
    // Start a fresh request after presave checked the new file as its owner.
    $this->resetAll();
    $block = $this->container->get('plugin.manager.block')->createInstance('visualizations_app', [
      'media_uuid' => $media->uuid(),
    ]);
    $this->assertContains($media->getConfigDependencyName(), $block->calculateDependencies()['content']);
    $selection = $this->container->get('plugin.manager.entity_reference_selection')->getInstance([
      'target_type' => 'media',
      'handler' => 'visualizations_app:media',
      'target_bundles' => ['visualizations_app'],
    ]);
    $this->assertInstanceOf(SelectionInterface::class, $selection);
    $this->assertFalse($block->access(new AnonymousUserSession()));
    $switcher = $this->container->get('account_switcher');
    $permissions = ['view media', 'configure interactive application placements'];
    $editor = $this->drupalCreateUser($permissions);
    $switcher->switchTo($editor);
    $this->assertTrue($block->access($editor));
    $this->assertSame(1, $selection->countReferenceableEntities('Route'));
    $this->assertSame('Route planner', $selection->getReferenceableEntities('Route')['visualizations_app'][$media->id()]);
    $this->assertArrayHasKey('application', $block->build());
    $this->assertArrayHasKey(0, $media->get('field_app_zip')->view(['type' => 'visualizations_app']));
    $switcher->switchBack();
    $targets = [
      'name',
      'field_app_zip',
      'field_app_summary',
      'field_app_entry',
      'field_app_script',
      'field_app_mount',
      'field_app_digest',
      'package',
      'uri',
    ];
    foreach ($targets as $target) {
      $role = 'deny_' . $target;
      Role::create(['id' => $role, 'label' => $role])->save();
      $denied = $this->drupalCreateUser($permissions);
      $denied->addRole($role);
      $denied->save();
      $switcher->switchTo($denied);
      $this->assertFalse($block->access($denied), $target);
      $this->assertArrayNotHasKey('application', $block->build());
      $this->assertArrayNotHasKey(0, $media->get('field_app_zip')->view(['type' => 'visualizations_app']));
      $this->assertSame([], $selection->getReferenceableEntities('Route'));
      $this->assertSame([], $selection->validateReferenceableEntities([$media->id()]));
      $switcher->switchBack();
    }
    $file = $media->get('field_app_zip')->entity;
    $this->assertInstanceOf(FileInterface::class, $file);
    $file->setFileUri('public://sample.zip');
    $this->assertFalse(AppMedia::access($media, $editor)->isAllowed());
  }

  /**
   * Tests the real Layout Builder form, anonymous rendering and revocation.
   */
  public function testPlacement(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalCreateContentType(['type' => 'page']);
    LayoutBuilderEntityViewDisplay::load('node.page.default')
      ->enableLayoutBuilder()->setOverridable()->save();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();
    Role::load('anonymous')->grantPermission('view media')->grantPermission('access content')->save();
    $page = $this->drupalCreateNode(['type' => 'page', 'status' => 1]);
    $media = $this->application();
    // Clear file references cached before the new Media item existed.
    $this->resetAll();
    $visitor = new AnonymousUserSession();
    $access = AppMedia::access($media, $visitor);
    $this->assertTrue($access->isAllowed());
    $this->assertContains('media:' . $media->id(), $access->getCacheTags());
    $this->assertContains('file:' . $media->get('field_app_zip')->target_id, $access->getCacheTags());
    $this->assertContains('languages:language_content', $access->getCacheContexts());
    $this->drupalGet('system/files/interactive-applications/sample.zip');
    $this->assertSession()->statusCodeEquals(403);
    $reviewer = $this->drupalCreateUser([
      'review interactive applications',
      'view media',
      'access content',
      'update any media',
      'create media',
    ]);
    $this->drupalLogin($reviewer);
    $this->drupalGet('media/add/visualizations_app');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->checkboxNotChecked('status[value]');
    $this->drupalGet($media->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('sample.zip');
    $this->assertSession()->linkNotExists('sample.zip');
    $this->assertSession()->buttonExists('Review package');
    $permissions = [
      'view media',
      'access content',
      'edit any page content',
      'configure editable page node layout overrides',
    ];
    $this->drupalLogin($this->drupalCreateUser($permissions));
    $layout = 'node/' . $page->id() . '/layout';
    $this->drupalGet($layout);
    $this->clickLink('Add block');
    $assert = $this->assertSession();
    $assert->linkNotExists('Interactive application from Media');
    $permissions[] = 'configure interactive application placements';
    $this->drupalLogin($this->drupalCreateUser($permissions));
    $this->drupalGet($layout);
    $this->clickLink('Add block');
    $this->clickLink('Interactive application from Media');
    $this->submitForm(['settings[media]' => $media->label() . ' (' . $media->id() . ')'], 'Add block');
    $assert->pageTextContains('View the saved page to use the interactive application.');
    $assert->responseNotContains('sample.zip');
    $this->submitForm([], 'Save layout');
    $this->drupalLogout();
    $this->drupalGet($page->toUrl());
    $assert->pageTextContains('The markers show the available routes.');
    $assert->responseNotContains('sample.zip');
    $this->drupalGet($page->toUrl());
    $assert->responseHeaderEquals('X-Drupal-Cache', 'HIT');
    $media->setNewRevision();
    $media->isDefaultRevision(FALSE);
    $media->set('field_app_summary', 'Draft routes.')->save();
    $this->assertFalse(AppMedia::access($media, $visitor)->isAllowed());
    $this->drupalGet($page->toUrl());
    $assert->pageTextNotContains('Draft routes.');
    $assert->pageTextContains('The markers show the available routes.');
    $published = Media::load($media->id());
    $published->setUnpublished()->save();
    $this->drupalGet($page->toUrl());
    $assert->pageTextNotContains('The markers show the available routes.');
  }

  /**
   * Checks protected file requests against a real login and a private ZIP.
   */
  public function testProtectedReads(): void {
    $media = $this->application();
    $this->resetAll();
    $config = $this->config('visualizations_app.settings');
    $config->set('protected', TRUE)->set('enabled', TRUE)->save();
    $account = $this->drupalCreateUser([
      'view media',
      'access content',
      'review interactive applications',
      'open protected interactive applications',
    ]);
    $this->drupalLogin($account);
    $stack = $this->container->get('request_stack');
    $options = $this->container->get('session_configuration')->getOptions($stack->getCurrentRequest());
    $sid = $this->getSession()->getCookie($options['name']);
    $this->assertIsString($sid);
    // Use the existing browser session ID without writing a second session.
    $session = new Session(new MockArraySessionStorage());
    $session->setId($sid);
    $session->start();
    $launch = Request::create('/launch', 'POST');
    $launch->setSession($session);
    $stack->push($launch);
    $switcher = $this->container->get('account_switcher');
    $switcher->switchTo($account);
    try {
      $id = (int) $media->id();
      $fid = (int) $media->get('field_app_zip')->target_id;
      $digest = (string) $media->get('field_app_digest')->value;
      $published = ReadAccess::issue($id, $digest, time() + 120);
      $preview = ReadAccess::issue(0, $digest, time() + 120, $fid);
      try {
        ReadAccess::issue(0, $digest, time() + 120);
        $this->fail('A preview must be bound to a file.');
      }
      catch (\RuntimeException $exception) {
        $this->assertNotEmpty($exception->getMessage());
      }
    }
    finally {
      $switcher->switchBack();
      $stack->pop();
    }
    $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $published);
    $this->assertNotSame($published, $preview);
    $store = $this->container->get('keyvalue.expirable')->get('visualizations_app.read_access');
    $this->assertNull($store->get($published));
    $key = hash('sha256', $published);
    $record = $store->get($key);
    $this->assertSame(Crypt::hashBase64($sid), $record['sid']);
    $this->assertStringNotContainsString($sid, serialize($record));
    $this->assertStringNotContainsString($published, serialize($record));
    $this->assertRead($published, 204);
    $this->assertRead($preview, 204);
    $this->assertRead($published . "\n", 404);
    $this->assertRead(str_repeat('a', 64), 404);
    $this->assertRead($published, 404, ['HTTP_ORIGIN' => 'https://example.org']);
    $this->assertRead($published, 404, ['CONTENT_TYPE' => 'text/plain']);
    $config->set('enabled', FALSE)->save();
    $this->assertRead($published, 404);
    $this->assertRead($preview, 204);
    $config->set('enabled', TRUE)->set('protected', FALSE)->save();
    $this->assertRead($published, 404);
    $this->assertRead($preview, 404);
    $config->set('protected', TRUE)->save();
    $this->assertRead($published, 204);
    // A preview still needs an accessible source, even without saved Media.
    $file = $media->get('field_app_zip')->entity;
    $this->assertInstanceOf(FileInterface::class, $file);
    $path = Review::path($file);
    $this->assertTrue(rename($path, $path . '.moved'));
    try {
      $this->assertRead($preview, 404);
    }
    finally {
      rename($path . '.moved', $path);
    }
    $this->assertRead($preview, 204);
    $media->setNewRevision();
    $media->set('field_app_summary', 'The latest route map.')->save();
    $this->assertRead($published, 404);
    $this->assertRead($preview, 204);
    $this->drupalLogout();
    $this->assertRead($published, 404);
    $this->assertRead($preview, 404);
  }

  /**
   * Checks the private response and restoration of the previous account.
   */
  private function assertRead(string $token, int $status, array $headers = []): void {
    $headers += ['CONTENT_TYPE' => 'application/octet-stream'];
    $request = Request::create('/interactive-application/check', 'POST', [], [], [], $headers, $token);
    $account = $this->container->get('current_user');
    $uid = $account->id();
    $response = (new ReadAccess())->check($request);
    $this->assertSame($status, $response->getStatusCode());
    $this->assertSame($status === 204 ? 'allowed' : NULL, $response->headers->get('X-App-Read'));
    $this->assertSame('', $response->getContent());
    $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    $this->assertSame($uid, $account->id());
  }

  /**
   * Builds a local package containing one static HTML page.
   */
  private function application(bool $check_approval = FALSE): Media {
    $directory = 'private://interactive-applications';
    $filesystem = $this->container->get('file_system');
    $filesystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $path = $filesystem->realpath($directory) . '/sample.zip';
    $archive = new \ZipArchive();
    $this->assertTrue($archive->open($path, \ZipArchive::CREATE));
    $archive->addFromString('index.html', '<!doctype html><title>Routes</title><p>Example routes.</p>');
    $archive->close();
    $publisher = $this->drupalCreateUser(['review interactive applications', 'view media', 'access content']);
    $file = File::create([
      'uri' => $directory . '/sample.zip',
      'uid' => $publisher->id(),
      'status' => 1,
    ]);
    $file->save();
    $media = Media::create([
      'bundle' => 'visualizations_app',
      'name' => 'Route planner',
      'status' => 1,
      'field_app_zip' => ['target_id' => $file->id()],
      'field_app_summary' => 'The markers show the available routes.',
      'field_app_entry' => 'index.html',
      'field_app_digest' => hash_file('sha256', $path),
    ]);
    // Simulate only scanner verdicts for the local fixture. Archive parsing,
    // presave checks, Media access and browser requests use the real services.
    $policy = $this->container->get('upload_guard.policy');
    $scanner = new class() {

      /**
       * Number of scans performed.
       */
      public int $calls = 0;

      /**
       * Returns a clean result tied to the actual file.
       */
      public function examine(FileInterface $file): array {
        $this->calls++;
        return [
          'verdict' => 'clean',
          'digest' => hash_file('sha256', (string) $file->getFileUri()),
        ];
      }

    };
    $switcher = $this->container->get('account_switcher');
    $switcher->switchTo($publisher);
    $this->container->set('upload_guard.policy', $scanner);
    try {
      $this->assertTrue($file->access('view'));
      if ($check_approval) {
        $unreviewed = clone $media;
        try {
          $unreviewed->save();
          $this->fail('A publisher must confirm the review before saving an application.');
        }
        catch (EntityStorageException $exception) {
          $this->assertTrue($unreviewed->isNew());
          $this->assertSame([], $this->container->get('entity_type.manager')->getStorage('media')->loadByProperties([
            'bundle' => 'visualizations_app',
          ]));
        }
      }
      $before = $scanner->calls;
      Review::approve($media);
      $media->save();
      $this->assertSame(2, $scanner->calls - $before);
    }
    finally {
      $this->container->set('upload_guard.policy', $policy);
      $switcher->switchBack();
    }
    return $media;
  }

}
