<?php

namespace Drupal\visualizations\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\visualizations\Catalog;
use Drupal\visualizations\ModelAuthoring;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows approved items without loading remote resources in administration.
 */
final class Library extends ControllerBase {

  /**
   * Constructs the library.
   */
  public function __construct(
    private readonly Catalog $catalog,
    private readonly ModelAuthoring $models,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new self($container->get('visualizations.catalog'), $container->get('visualizations.model_authoring'));
  }

  /**
   * Links provider settings only for users who may administer them.
   */
  public function build(): array {
    $build['#cache']['max-age'] = 0;
    $build['intro'] = [
      '#plain_text' => $this->t('Choose an approved item when editing a @field field or creating media. Use @placements to find blocks in individual page layouts.', [
        '@field' => $this->t('Visualization'),
        '@placements' => $this->t('Placements'),
      ]),
    ];
    $build['model_choices'] = $this->models->choices();
    $providers = $this->catalog->providers();
    if (!$providers) {
      $build['help'] = ['#markup' => $this->t('<p>No providers are available. Enable a compatible module such as ArcGIS, then approve items in its settings.</p>')];
    }
    foreach ($providers as $id => $provider) {
      $group = [
        '#type' => 'details',
        '#title' => $provider['label'],
        '#open' => TRUE,
      ];
      if (isset($provider['settings'])) {
        $url = Url::fromRoute($provider['settings']);
        if ($url->access()) {
          $group['settings'] = Link::fromTextAndUrl($this->t('Manage @provider', ['@provider' => $provider['label']]), $url)->toRenderable();
        }
      }
      $labels = array_column($provider['items'], 'label');
      natcasesort($labels);
      $group['items'] = [
        '#theme' => 'item_list',
        '#items' => array_map(static fn($label) => ['#plain_text' => $label], $labels),
        '#empty' => isset($provider['settings']) ? $this->t('No items have been approved yet.') : $this->t('Place this block directly in Layout Builder.'),
      ];
      $group['usage'] = Link::createFromRoute($this->t('Find @provider placements', ['@provider' => $provider['label']]), 'visualizations.placements', [], ['query' => ['type' => $provider['block']]])->toRenderable();
      $build['provider_' . $id] = $group;
    }
    return $build;
  }

}
