<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Session\AccountInterface;
use Drupal\visualizations\Entity\AttributeTableInterface;

/**
 * Saves an accessible attribute table as an unpublished draft for review.
 *
 * Implementations must never publish the new entity. Reviewers use the
 * site's normal access and publication workflow.
 */
interface AttributeTableDraftInterface {

  /**
   * Creates an unpublished attribute table from selected DBF columns.
   *
   * @param \Drupal\visualizations\DbfTable $table
   *   Selected fields and row values.
   * @param string $caption
   *   Visible table caption.
   * @param string $summary
   *   Screen-reader summary, referenced from the table.
   * @param \Drupal\Core\Session\AccountInterface $author
   *   Account stored as the entity owner.
   *
   * @return \Drupal\visualizations\Entity\AttributeTableInterface
   *   The saved, unpublished entity.
   *
   * @throws \RuntimeException
   *   The caption, summary or table is empty, or the entity saved as published.
   */
  public function saveDraft(DbfTable $table, string $caption, string $summary, AccountInterface $author): AttributeTableInterface;

}
