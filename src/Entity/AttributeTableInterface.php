<?php

declare(strict_types=1);

namespace Drupal\visualizations\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * An unpublished or reviewed accessible table of shapefile attributes.
 */
interface AttributeTableInterface extends ContentEntityInterface, EntityOwnerInterface, EntityPublishedInterface, EntityChangedInterface {

  /**
   * Returns the visible caption.
   */
  public function getCaption(): string;

  /**
   * Returns the screen-reader summary.
   */
  public function getSummary(): string;

  /**
   * Returns selected column descriptors in display order.
   *
   * @return list<array{name: string, type: string, length: int}>
   *   Field descriptors.
   */
  public function getColumns(): array;

  /**
   * Returns row values keyed by field name.
   *
   * @return list<array<string, string>>
   *   Decoded records.
   */
  public function getRows(): array;

  /**
   * Builds an accessible table render array with escaped cell values.
   *
   * @return array<string, mixed>
   *   A render array with caption, column headers and a summary.
   */
  public function toRenderable(): array;

}
