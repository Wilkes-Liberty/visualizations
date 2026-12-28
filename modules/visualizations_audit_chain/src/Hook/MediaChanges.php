<?php

declare(strict_types=1);

namespace Drupal\visualizations_audit_chain\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\audit_chain\AuditChainLoggerInterface;
use Drupal\media\MediaInterface;

/**
 * Records saves and deletions of qualified Media, never render operations.
 */
final class MediaChanges {

  /**
   * Constructs the Media observer.
   */
  public function __construct(
    private readonly AuditChainLoggerInterface $audit,
    private readonly LoggerChannelFactoryInterface $channels,
  ) {}

  /**
   * Records a new item.
   */
  #[Hook('media_insert')]
  public function insert(MediaInterface $media): void {
    $this->record($media, 'media_insert');
  }

  /**
   * Records a save, including a draft that leaves the default revision intact.
   */
  #[Hook('media_update')]
  public function update(MediaInterface $media): void {
    $this->record($media, 'media_update');
  }

  /**
   * Records deletion of a Media entity.
   */
  #[Hook('media_delete')]
  public function delete(MediaInterface $media): void {
    $this->record($media, 'media_delete');
  }

  /**
   * Uses the stored definition, independently of the writer's view access.
   */
  private function record(MediaInterface $media, string $operation): void {
    try {
      if ($media->getSource()->getPluginId() !== 'visualization') {
        return;
      }
      $this->audit->log('visualizations', $operation, [
        'entity_type' => 'media',
        'id' => (int) $media->id(),
        'revision' => (int) $media->getRevisionId(),
        'default_revision' => $media->isDefaultRevision(),
        'published' => $media->isPublished(),
      ]);
    }
    catch (\Throwable) {
      try {
        $this->channels->get('visualizations_audit_chain')->error('Unable to record the Media operation in Audit Chain.');
      }
      catch (\Throwable) {
        // A second logging failure must leave the original operation intact.
      }
    }
  }

}
