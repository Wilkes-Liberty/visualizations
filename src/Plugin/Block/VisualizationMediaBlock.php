<?php

declare(strict_types=1);

namespace Drupal\visualizations\Plugin\Block;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\MediaInterface;
use Drupal\visualizations\Catalog;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Places a shared visualization without copying its source or alternative.
 */
#[Block(
  id: 'visualizations_media',
  admin_label: new TranslatableMarkup('Visualization from Media'),
  category: new TranslatableMarkup('Media'),
)]
final class VisualizationMediaBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Local ID for the access and build calls on this block instance only.
   */
  protected ?string $resolvedId = NULL;

  /**
   * Constructs the Media placement.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityRepositoryInterface $repository,
    protected EntityTypeManagerInterface $manager,
    protected AccountInterface $account,
    protected Catalog $catalog,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition,
      $container->get('entity.repository'),
      $container->get('entity_type.manager'),
      $container->get('current_user'),
      $container->get('visualizations.catalog'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['media_uuid' => '', 'loading' => 'media'];
  }

  /**
   * Loads the default revision, even when the editor can see a pending draft.
   */
  private function media(): ?MediaInterface {
    $uuid = $this->configuration['media_uuid'];
    if (!$uuid) {
      return NULL;
    }
    // Reuse core's entity cache without retaining an old translation or
    // carrying a prior access decision into another render.
    $media = $this->resolvedId ? $this->manager->getStorage('media')->load($this->resolvedId) : NULL;
    if (!$media || $media->uuid() !== $uuid) {
      $media = $this->repository->loadEntityByUuid('media', $uuid);
      if (!$media) {
        return NULL;
      }
      $this->resolvedId = (string) $media->id();
    }
    return $this->repository->getTranslationFromContext($media);
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): array {
    $dependencies = parent::calculateDependencies();
    if ($media = $this->media()) {
      $dependencies['content'][] = $media->getConfigDependencyName();
    }
    return $dependencies;
  }

  /**
   * Keeps both denied and successful results sensitive to translation changes.
   */
  private function allowed(?MediaInterface $media, AccountInterface $account): AccessResultInterface {
    if (!$media) {
      return AccessResult::forbidden()->addCacheTags(['media_list']);
    }
    $access = AccessResult::allowedIf($media->isPublished())
      ->addCacheableDependency($media)
      ->addCacheContexts(['languages:language_content'])
      ->andIf($media->access('view', $account, TRUE));
    $source = $media->getSource();
    $name = $source->getConfiguration()['source_field'] ?? '';
    if (!$access->isAllowed() || $source->getPluginId() !== 'visualization'
      || !$media->hasField($name) || count($media->get($name)) !== 1) {
      return AccessResult::forbidden()->addCacheableDependency($access);
    }
    $field = $media->get($name);
    $item = $field->getValue()[0];
    if (empty($item['value']) || trim($item['alternative'] ?? '') === '') {
      return AccessResult::forbidden()->addCacheableDependency($access);
    }
    return $access->andIf($field->access('view', $account, TRUE));
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    return $this->allowed($this->media(), $account);
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $types = $this->manager->getStorage('media_type')->loadByProperties(['source' => 'visualization']);
    $media = $this->media();
    $form['media'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Visualization'),
      '#target_type' => 'media',
      '#selection_settings' => ['target_bundles' => array_keys($types)],
      '#required' => TRUE,
      '#default_value' => $this->allowed($media, $this->account)->isAllowed() ? $media : NULL,
      '#description' => $types
        ? $this->t('Choose published Media. Each placement follows its current translation and text alternative.')
        : $this->t('Create a Media type with the Visualization source before placing this block.'),
    ];
    $form['loading'] = [
      '#type' => 'select',
      '#title' => $this->t('Load interactive content'),
      '#options' => [
        'media' => $this->t('Use the Media setting'),
        'request' => $this->t('When the visitor requests it'),
        'immediate' => $this->t('When the page opens'),
      ],
      '#default_value' => $this->configuration['loading'],
      '#description' => $this->t('This choice affects only this placement. Loading on request can delay contact with external services.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $id = $form_state->getValue('media');
    $media = $id ? $this->manager->getStorage('media')->load($id) : NULL;
    $translation = $media ? $this->repository->getTranslationFromContext($media) : NULL;
    if (!$this->allowed($translation, $this->account)->isAllowed()) {
      $form_state->setErrorByName('media', $this->t('The Visualization field must be a published, accessible visualization.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $media = $this->manager->getStorage('media')->load($form_state->getValue('media'));
    $this->configuration['media_uuid'] = $media->uuid();
    $this->configuration['loading'] = $form_state->getValue('loading');
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    // Layout Builder may skip blockAccess() in preview.
    $media = $this->media();
    $access = $this->allowed($media, $this->account);
    $build = [];
    CacheableMetadata::createFromObject($access)->applyTo($build);
    if (!$media || !$access->isAllowed()) {
      return $build;
    }
    $item = $media->get($media->getSource()->getConfiguration()['source_field'])->getValue()[0];
    if ($this->inPreview) {
      $build['preview'] = ['#plain_text' => $item['alternative']];
      return $build;
    }
    $loading = $this->configuration['loading'];
    $build['visualization'] = $this->catalog->render(
      $item['value'],
      $item['alternative'],
      $loading === 'media' ? ($item['loading'] ?? 'inherit') : $loading,
    );
    return $build;
  }

}
