<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\visualizations\Entity\AttributeTableInterface;

/**
 * Renders stored attributes as an accessible table, not as raw field values.
 */
final class AttributeTableViewBuilder extends EntityViewBuilder {

  /**
   * {@inheritdoc}
   */
  public function view(EntityInterface $entity, $view_mode = 'full', $langcode = NULL): array {
    if (!$entity instanceof AttributeTableInterface) {
      return parent::view($entity, $view_mode, $langcode);
    }
    $build = $entity->toRenderable();
    $build['#cache']['contexts'][] = 'user.permissions';
    $build['#cache']['tags'] = $entity->getCacheTags();
    return $build;
  }

}
