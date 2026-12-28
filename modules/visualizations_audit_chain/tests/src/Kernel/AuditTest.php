<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_audit_chain\Kernel;

use Drupal\media\Entity\Media;
use Drupal\file\Entity\File;
use Drupal\user\Entity\User;
use Drupal\audit_chain\AuditChainLoggerInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies scoped inserts on an independent site without MCP tools.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AuditTest extends KernelTestBase {

  use \Drupal\Tests\media\Traits\MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'file', 'filter', 'image', 'options', 'text',
    'key', 'encrypt', 'audit_chain', 'visualizations', 'visualizations_audit_chain',
    'media', 'node', 'block', 'path_alias', 'language',
    'layout_builder', 'layout_discovery',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!interface_exists(AuditChainLoggerInterface::class)) {
      $this->markTestSkipped('Audit Chain is optional.');
    }
    parent::setUp();
    $this->installSchema('audit_chain', ['audit_chain_log', 'audit_chain_mutex']);
    $this->container->get('database')->insert('audit_chain_mutex')
      ->fields(['id' => 1, 'locked' => 1])->execute();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user', 'field', 'audit_chain']);
  }

  /**
   * Verifies change evidence, irrelevant operations and metadata minimization.
   */
  public function testAudit(): void {
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['media', 'file', 'language']);
    User::create(['uid' => 1, 'name' => 'admin', 'status' => 1])->save();
    $type = $this->createMediaType('file', ['id' => 'unrelated']);
    $source = $type->getSource()->getConfiguration()['source_field'];
    $file = File::create([
      'uri' => 'public://sensitive.obj',
      'filename' => 'sensitive.obj',
      'filesize' => 42,
      'status' => 1,
    ]);
    $file->save();
    $other = Media::create([
      'bundle' => 'unrelated',
      'name' => 'sensitive',
      $source => ['target_id' => $file->id()],
    ]);
    $other->save();
    $type = $this->createMediaType('visualization', ['id' => 'chart']);
    $source = $type->getSource()->getConfiguration()['source_field'];
    $media = Media::create([
      'bundle' => 'chart',
      'status' => 1,
      'name' => 'sensitive',
      $source => [
        'value' => 'example/sample',
        'alternative' => 'sensitive',
        'loading' => 'request',
      ],
    ]);
    $media->save();
    $media->access('view');
    $media->access('view');
    $media->setNewRevision(TRUE);
    $media->setUnpublished()->save();
    $next = $media->createDuplicate();
    $media->delete();
    $rows = $this->container->get('database')->select('audit_chain_log', 'a')
      ->fields('a')
      ->condition('channel', 'visualizations')
      ->orderBy('id')
      ->execute()->fetchAll();
    $this->assertSame(['media_insert', 'media_update', 'media_delete'], array_column($rows, 'operation'));
    $this->assertStringNotContainsString('sensitive', json_encode($rows, JSON_THROW_ON_ERROR));
    $this->assertTrue($this->container->get('audit_chain.logger')->verify()['ok']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('mcp_sentinel'));
    $logger = $this->container->get('audit_chain.logger');
    $metadata = array_map(static fn ($row) => $logger->decodeMetadata($row->metadata), $rows);
    $this->assertSame([TRUE, FALSE, FALSE], array_column($metadata, 'published'));
    $this->assertSame([(string) $media->id()], array_unique(array_column($rows, 'entity_id')));
    $this->assertNotSame($metadata[0]['revision'], $metadata[1]['revision']);
    // Lose the mutex in the isolated fixture to simulate an append failure.
    $database = $this->container->get('database');
    $database->delete('audit_chain_mutex')->condition('id', 1)->execute();
    $another = $next->createDuplicate();
    $another->save();
    $this->assertFalse($another->isNew());
    $database->insert('audit_chain_mutex')->fields(['id' => 1, 'locked' => 1])->execute();
    $this->assertTrue($this->container->get('module_installer')->uninstall(['visualizations_audit_chain']));
    $next->save();
    $this->assertSame(count($rows), (int) $this->container->get('database')
      ->select('audit_chain_log', 'a')
      ->condition('channel', 'visualizations')
      ->countQuery()->execute()->fetchField());
  }

}
