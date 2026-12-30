<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Plugin\Block;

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
use Drupal\Core\Url;
use Drupal\media\MediaInterface;
use Drupal\visualizations_app\AppMedia;
use Drupal\visualizations_app\AppViewer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Places the published version of a reusable application by UUID.
 */
#[Block(
  id: 'visualizations_app',
  admin_label: new TranslatableMarkup('Interactive application from Media'),
  category: new TranslatableMarkup('Media'),
)]
final class AppBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the application placement.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityRepositoryInterface $repository,
    protected EntityTypeManagerInterface $manager,
    protected AccountInterface $account,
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
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['media_uuid' => '', 'label_display' => '0'] + parent::defaultConfiguration();
  }

  /**
   * Loads the current translation of the default revision.
   */
  private function media(): ?MediaInterface {
    $uuid = $this->configuration['media_uuid'];
    $media = $uuid ? $this->repository->loadEntityByUuid('media', $uuid) : NULL;
    return $media ? $this->repository->getTranslationFromContext($media) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    return AppMedia::access($this->media(), $account);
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
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    if (!$this->account->hasPermission('configure interactive application placements')) {
      $form['notice'] = ['#plain_text' => $this->t('You do not have permission to place interactive applications.')];
      return $form;
    }
    $media = $this->media();
    $form['media'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Interactive application'),
      '#target_type' => 'media',
      '#selection_handler' => 'visualizations_app:media',
      '#selection_settings' => ['target_bundles' => ['visualizations_app']],
      '#required' => TRUE,
      '#default_value' => AppMedia::access($media, $this->account)->isAllowed() ? $media : NULL,
      '#description' => $this->t('Search by name for a published application. Publishing a new version updates every page that uses it.'),
    ];
    $url = Url::fromRoute('entity.media.add_form', ['media_type' => 'visualizations_app']);
    $form['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Create an interactive application in a new tab'),
      '#url' => $url,
      '#attributes' => ['target' => '_blank', 'rel' => 'noopener'],
      '#access' => $this->account->hasPermission('review interactive applications') && $url->access(),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    if (!$this->account->hasPermission('configure interactive application placements')) {
      $form_state->setErrorByName('media', $this->t('You do not have permission to place interactive applications.'));
      return;
    }
    $id = $form_state->getValue('media');
    $media = $id ? $this->manager->getStorage('media')->load($id) : NULL;
    $translation = $media ? $this->repository->getTranslationFromContext($media) : NULL;
    if (!AppMedia::access($translation, $this->account)->isAllowed()) {
      $form_state->setErrorByName('media', $this->t('Select a published interactive application that you can view.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    if ($this->account->hasPermission('configure interactive application placements')) {
      $media = $this->manager->getStorage('media')->load($form_state->getValue('media'));
      $this->configuration['media_uuid'] = $media->uuid();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    // Layout Builder may skip block access checks in a preview.
    $media = $this->media();
    $access = AppMedia::access($media, $this->account);
    $build = [];
    CacheableMetadata::createFromObject($access)->applyTo($build);
    if (!$media || !$access->isAllowed()) {
      return $build;
    }
    if ($this->inPreview) {
      $build['preview'] = [
        '#markup' => $this->t('<strong>@title</strong> — View the saved page to use the interactive application.', [
          '@title' => $media->label(),
        ]),
      ];
    }
    else {
      $build['application'] = AppViewer::build($media);
    }
    return $build;
  }

}
