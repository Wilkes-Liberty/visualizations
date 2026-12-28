<?php

declare(strict_types=1);

namespace Drupal\visualizations_contract_test\Plugin\Block;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations\DataProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Example third-party provider with typed settings and local fallback markup.
 */
#[Block(
  id: 'contract_visualization',
  admin_label: new TranslatableMarkup('Contract visualization'),
  category: new TranslatableMarkup('Visualizations'),
)]
final class ContractVisualization extends BlockBase implements ContainerFactoryPluginInterface, DataProviderInterface {

  /**
   * Constructs the example provider.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected string $libraryFile,
    protected StateInterface $state,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $path = $container->get('extension.list.module')->getPath('visualizations_contract_test');
    $root = $container->getParameter('app.root');
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      "$root/$path/js/viewer.js",
      $container->get('state'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['item' => '', 'alternative' => '', 'loading' => 'inherit'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['visualizations_contract_test']);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), [
      'languages:language_interface',
      'user.permissions',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'access content');
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $options = [];
    foreach (visualizations_contract_test_items() as $id => $item) {
      $options[$id] = $item['title'];
    }
    $form['item'] = [
      '#type' => 'select',
      '#title' => $this->t('Approved visualization'),
      '#options' => $options,
      '#required' => TRUE,
      '#default_value' => $this->configuration['item'],
      '#description' => $this->t('Choose an approved item from the contract catalog.'),
    ];
    $form['alternative'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text alternative'),
      '#default_value' => $this->configuration['alternative'],
      '#required' => TRUE,
      '#description' => $this->t('Summarize the main findings in plain text without HTML.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $text = trim((string) $form_state->getValue('alternative'));
    if ($text === '' || strip_tags($text) !== $text) {
      $form_state->setErrorByName('alternative', $this->t('The Text alternative field must be a plain-text summary without HTML.'));
    }
    $item = (string) $form_state->getValue('item');
    if (!isset(visualizations_contract_test_items()[$item])) {
      $form_state->setErrorByName('item', $this->t('The Approved visualization field must be an item from the contract catalog.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['item'] = $form_state->getValue('item');
    $this->configuration['alternative'] = trim((string) $form_state->getValue('alternative'));
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): array {
    $dependencies = parent::calculateDependencies();
    $dependencies['module'][] = 'visualizations_contract_test';
    return $dependencies;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|null
   *   Documented public fields, or NULL when the item is unavailable.
   */
  public function publicData(): ?array {
    $id = $this->configuration['item'];
    $item = is_string($id) ? (visualizations_contract_test_items()[$id] ?? NULL) : NULL;
    $withdrawn = $this->state->get('visualizations_contract_test.withdrawn', []);
    if (!is_array($item) || in_array($id, $withdrawn, TRUE)) {
      return NULL;
    }
    $data = array_intersect_key($item, array_flip(['kind', 'title', 'attribution']));
    if (($item['kind'] ?? NULL) === 'map') {
      return $data + array_intersect_key($item, array_flip(['tiles', 'latitude', 'longitude', 'zoom']));
    }
    if (($item['kind'] ?? NULL) === 'model') {
      $files = [];
      foreach ($item['files'] ?? [] as $name) {
        if (is_string($name) && preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $name)) {
          $files[] = $name;
        }
      }
      $data['format'] = is_string($item['format'] ?? NULL) ? $item['format'] : '';
      $data['files'] = $files;
      return $data;
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $text = trim((string) $this->configuration['alternative']);
    $item = $this->publicData();
    if ($text === '' || strip_tags($text) !== $text || !$item) {
      return ['#plain_text' => $text];
    }
    $build = [
      'title' => ['#plain_text' => $item['title']],
      'alternative' => ['#plain_text' => $text],
      'attribution' => ['#plain_text' => $item['attribution']],
    ];
    if ($item['kind'] === 'model') {
      $build['files'] = [
        '#theme' => 'item_list',
        '#items' => array_map(static fn(string $name): array => ['#plain_text' => $name], $item['files']),
      ];
      return $build;
    }
    if (is_file($this->libraryFile)) {
      $build['#attached']['library'][] = 'visualizations_contract_test/viewer';
    }
    return $build;
  }

}
