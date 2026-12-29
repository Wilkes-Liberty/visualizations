<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\visualizations\Entity\AttributeTableInterface;

/**
 * Lists attribute table drafts for review without exposing raw JSON storage.
 */
final class AttributeTableListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['caption'] = $this->t('Caption');
    $header['status'] = $this->t('Publication');
    $header['owner'] = $this->t('Author');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof AttributeTableInterface) {
      return parent::buildRow($entity);
    }
    $row['caption'] = $entity->toLink();
    $row['status'] = $entity->isPublished() ? $this->t('Published') : $this->t('Unpublished draft');
    $row['owner'] = $entity->getOwner()->getDisplayName();
    return $row + parent::buildRow($entity);
  }

}
