<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\visualizations\Entity\AttributeTableInterface;

/**
 * Limits drafts to authors and unpublished review to a dedicated permission.
 */
final class AttributeTableAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if (!$entity instanceof AttributeTableInterface) {
      return AccessResult::neutral();
    }
    $review = AccessResult::allowedIfHasPermission($account, 'review visualization attribute tables');
    return match ($operation) {
      'view' => $entity->isPublished()
        ? AccessResult::allowedIfHasPermission($account, 'access content')
          ->addCacheableDependency($entity)
        : AccessResult::allowedIf($account->hasPermission('review visualization attribute tables')
          || ($account->hasPermission('draft visualization attribute tables')
            && (int) $entity->getOwnerId() === (int) $account->id()))
          ->cachePerPermissions()
          ->cachePerUser()
          ->addCacheableDependency($entity),
      'update', 'delete' => $review->addCacheableDependency($entity),
      default => AccessResult::neutral(),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'draft visualization attribute tables');
  }

}
