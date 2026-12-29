<?php

declare(strict_types=1);

namespace Drupal\visualizations\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\visualizations\Entity\AttributeTableInterface;

/**
 * Forces new attribute tables to stay unpublished.
 */
final class AttributeTableHooks {

  /**
   * Implements hook_entity_presave().
   *
   * Reviewers may publish an existing entity. Creation always stores a draft
   * so import and form callers cannot auto-publish.
   */
  #[Hook('entity_presave')]
  public function presave(EntityInterface $entity): void {
    if ($entity instanceof AttributeTableInterface && $entity->isNew()) {
      $entity->setUnpublished();
    }
  }

}
