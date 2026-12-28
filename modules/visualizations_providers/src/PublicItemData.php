<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\visualizations\DataProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a single approved item without disclosing the rest of the catalog.
 */
final class PublicItemData extends ControllerBase {

  /**
   * Constructs the item data controller.
   */
  public function __construct(protected BlockManagerInterface $blocks) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('plugin.manager.block'));
  }

  /**
   * Returns no item when the viewer is inaccessible or approval is withdrawn.
   */
  public function get(string $id): CacheableJsonResponse {
    $block = $this->blocks->createInstance('public_visualization', ['item' => $id]);
    $access = $block->access($this->currentUser(), TRUE);
    $cache = CacheableMetadata::createFromObject($block)->addCacheableDependency($access);
    $data = $access->isAllowed() && $block instanceof DataProviderInterface ? $block->publicData() : NULL;
    $response = new CacheableJsonResponse($data ?? ['error' => 'unavailable'], $data ? 200 : 404);
    $response->addCacheableDependency($cache);
    return $response;
  }

}
