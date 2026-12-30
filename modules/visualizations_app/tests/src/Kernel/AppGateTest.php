<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_app\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\Role;
use Drupal\visualizations_app\AppGate;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Covers the optional application launch check and independent file gates.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AppGateTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'filter',
    'media',
    'entity_test',
    'visualizations_app',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('entity_test');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'user', 'field', 'file', 'media', 'visualizations_app']);
  }

  /**
   * Creates a private file entity without exposing an application archive.
   */
  private function package(): FileInterface {
    $file = File::create([
      'uri' => 'private://interactive-applications/example.zip',
      'uid' => 1,
      'status' => 1,
    ]);
    $file->save();
    return $file;
  }

  /**
   * Optional integration stays off until roles are selected.
   */
  public function testWithoutFileGate(): void {
    $file = $this->package();
    $this->assertTrue(AppGate::allows($file));
    $config = $this->config('visualizations_app.settings');
    $config->set('gate_roles', ['authenticated'])->save();
    $this->assertFalse(AppGate::allows($file));
    $config->set('gate_roles', [])->save();
    $this->assertTrue(AppGate::allows($file));
    $file->setFileUri('public://example.zip');
    $this->assertFalse(AppGate::allows($file));
  }

  /**
   * Uses the installed Authenticated access method and live resolver.
   */
  public function testAuthenticatedAccess(): void {
    if (version_compare(\Drupal::VERSION, '11.4.0', '<')
      || !isset($this->container->get('extension.list.module')->getList()['file_gate'])) {
      $this->markTestSkipped('The optional File Gate integration requires File Gate and Drupal 11.4 or later.');
    }
    $this->enableModules(['file_gate']);
    $this->installConfig(['file_gate']);
    $file = $this->package();
    $account = $this->container->get('current_user');
    $account->setAccount(new AnonymousUserSession());
    $this->assertTrue(AppGate::allows($file));
    $config = $this->config('visualizations_app.settings');
    $config->set('gate_roles', ['authenticated'])->save();
    $this->assertFalse(AppGate::allows($file));
    $this->createUser();
    $member = $this->createUser();
    $account->setAccount($member);
    $this->assertTrue(AppGate::allows($file));
    $config->set('gate_roles', ['0'])->save();
    $this->assertFalse(AppGate::allows($file));
    Role::create(['id' => 'partner', 'label' => 'Partner'])->save();
    Role::create(['id' => 'member', 'label' => 'Member'])->save();
    $config->set('gate_roles', ['partner', 'member'])->save();
    $this->assertFalse(AppGate::allows($file));
    $member->addRole('member');
    $member->save();
    $this->assertTrue(AppGate::allows($file));
    $member->removeRole('member');
    $member->save();
    $this->assertFalse(AppGate::allows($file));
    $member->addRole('partner');
    $member->save();
    $this->assertTrue(AppGate::allows($file));

    // An unavailable plugin must never turn a role restriction into access.
    $manager = $this->container->get('plugin.manager.file_gate.gate_method');
    $this->container->set('plugin.manager.file_gate.gate_method', new \stdClass());
    try {
      $this->assertFalse(AppGate::allows($file));
    }
    finally {
      $this->container->set('plugin.manager.file_gate.gate_method', $manager);
    }
    $this->assertTrue(AppGate::allows($file));

    // A configured gate on the package storage blocks even an unattached ZIP.
    $storage = FieldStorageConfig::loadByName('media', 'field_app_zip');
    $this->assertNotNull($storage);
    $storage->setThirdPartySetting('file_gate', 'gated', TRUE);
    $storage->setThirdPartySetting('file_gate', 'method', 'authenticated');
    $storage->save();
    $this->assertFalse(AppGate::allows($file));
    $storage->unsetThirdPartySetting('file_gate', 'gated');
    $storage->unsetThirdPartySetting('file_gate', 'method');
    $storage->save();
    $this->assertTrue(AppGate::allows($file));

    // An independent reference added after a successful check takes priority.
    $other = FieldStorageConfig::create([
      'entity_type' => 'entity_test',
      'field_name' => 'field_gated',
      'type' => 'file',
      'settings' => ['uri_scheme' => 'private'],
    ]);
    $other->setThirdPartySetting('file_gate', 'gated', TRUE);
    $other->setThirdPartySetting('file_gate', 'method', 'signed_url');
    $other->save();
    FieldConfig::create(['field_storage' => $other, 'bundle' => 'entity_test', 'label' => 'Document'])->save();
    EntityTest::create(['name' => 'Reference', 'field_gated' => ['target_id' => $file->id()]])->save();
    $this->assertTrue($this->container->get('file_gate.resolver')->isGated($file));
    $this->assertFalse(AppGate::allows($file));
    $config->set('gate_roles', [])->save();
    $this->assertFalse(AppGate::allows($file));
  }

}
