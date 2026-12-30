<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\MediaInterface;
use Drupal\visualizations_app\AppMedia;
use Drupal\visualizations_app\AppViewer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows a reviewed application without linking to the private package.
 */
#[FieldFormatter(
  id: 'visualizations_app',
  label: new TranslatableMarkup('Interactive application'),
  field_types: ['file'],
)]
final class AppFormatter extends FormatterBase {

  /**
   * The current visitor.
   */
  protected AccountInterface $account;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->account = $container->get('current_user');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getTargetEntityTypeId() === 'media'
      && $field_definition->getTargetBundle() === 'visualizations_app'
      && $field_definition->getName() === 'field_app_zip';
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $media = $items->getEntity();
    if (!$media instanceof MediaInterface || !self::isApplicable($items->getFieldDefinition())) {
      return [];
    }
    $access = AppMedia::access($media, $this->account);
    $build = [];
    CacheableMetadata::createFromObject($access)->applyTo($build);
    if ($access->isAllowed()) {
      $build[0] = AppViewer::build($media);
    }
    return $build;
  }

}
