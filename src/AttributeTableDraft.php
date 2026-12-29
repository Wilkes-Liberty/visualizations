<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\visualizations\Entity\AttributeTableInterface;

/**
 * Persists selected attributes as an unpublished entity for later review.
 *
 * New entities are forced unpublished here and again in presave so a caller
 * cannot publish by passing status on create().
 */
final class AttributeTableDraft implements AttributeTableDraftInterface {

  /**
   * Constructs the draft writer.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function saveDraft(DbfTable $table, string $caption, string $summary, AccountInterface $author): AttributeTableInterface {
    $caption = trim($caption);
    $summary = trim($summary);
    if ($caption === '' || $summary === '' || $table->fields === []) {
      throw new \RuntimeException('A draft table needs a caption, summary and at least one column.');
    }
    if (!$author->isAuthenticated()) {
      throw new \RuntimeException('A signed-in author is required to save a table draft.');
    }
    $storage = $this->entityTypeManager->getStorage('visualization_attribute_table');
    /** @var \Drupal\visualizations\Entity\AttributeTableInterface $entity */
    $entity = $storage->create([
      'caption' => $caption,
      'summary' => $summary,
      'columns' => Json::encode($table->fields),
      'rows' => Json::encode($table->rows),
      'uid' => $author->id(),
      'status' => FALSE,
    ]);
    $entity->setUnpublished();
    $entity->save();
    if ($entity->isPublished()) {
      throw new \RuntimeException('Attribute tables cannot be published from this workflow.');
    }
    return $entity;
  }

}
