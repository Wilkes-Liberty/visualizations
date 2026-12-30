<?php

declare(strict_types=1);

namespace Drupal\visualizations_lifecycle_test;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shared markup, consent and library attachment for the example providers.
 */
abstract class LifecycleVisualization extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the example provider.
   */
  final public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected string $modulePath,
    protected StateInterface $state,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('extension.list.module')
        ->getPath('visualizations_lifecycle_test'),
      $container->get('state'),
    );
  }

  /**
   * Machine name used in data attributes and engine files.
   */
  abstract protected function kind(): string;

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'item' => 'sample',
      'alternative' => '',
      'loading' => 'request',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(
      parent::getCacheTags(),
      ['visualizations_lifecycle_test'],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['alternative'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text alternative'),
      '#default_value' => $this->configuration['alternative'],
      '#required' => TRUE,
    ];
    $form['loading'] = [
      '#type' => 'select',
      '#title' => $this->t('Load interactive content'),
      '#options' => [
        'request' => $this->t('When the visitor requests it'),
        'immediate' => $this->t('When the page opens'),
      ],
      '#default_value' => $this->configuration['loading'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $text = trim((string) $form_state->getValue('alternative'));
    if ($text === '' || strip_tags($text) !== $text) {
      $form_state->setErrorByName(
        'alternative',
        $this->t('The Text alternative field must be a plain-text summary without HTML.'),
      );
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $text = trim((string) $form_state->getValue('alternative'));
    $this->configuration['alternative'] = $text;
    $loading = $form_state->getValue('loading');
    $this->configuration['loading'] = $loading === 'immediate' ? 'immediate' : 'request';
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $text = trim((string) $this->configuration['alternative']);
    if ($text === '' || strip_tags($text) !== $text) {
      return ['#plain_text' => $text];
    }
    $kind = $this->kind();
    $loading = $this->configuration['loading'] === 'immediate' ? 'immediate' : 'request';
    $failed = (array) $this->state->get('visualizations_lifecycle_test.fail', []);
    $engine = in_array($kind, $failed, TRUE)
      ? base_path() . 'visualizations-lifecycle-test/missing.js'
      : base_path() . $this->modulePath . '/js/' . $kind . '-engine.js';
    $open = $this->t('Open @kind view', ['@kind' => ucfirst($kind)]);
    return [
      '#attached' => [
        'library' => ['visualizations_lifecycle_test/' . $kind],
      ],
      'alternative' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $text,
      ],
      'viewer' => [
        '#type' => 'container',
        '#attributes' => [
          'data-lifecycle-viewer' => $kind,
          'data-engine' => $engine,
          'data-title' => ucfirst($kind),
          'data-loading' => $loading,
        ],
        'button' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $open,
          '#attributes' => [
            'type' => 'button',
            'hidden' => TRUE,
            'aria-expanded' => 'false',
          ],
        ],
        'stage' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => [
            'class' => ['lifecycle-visualization__stage'],
            'hidden' => TRUE,
          ],
        ],
        'status' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['role' => 'status'],
        ],
      ],
    ];
  }

}
