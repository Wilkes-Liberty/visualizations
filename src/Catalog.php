<?php

namespace Drupal\visualizations;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Resolves approved references against installed block plugins at render time.
 */
final class Catalog {

  /**
   * Constructs the catalog.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $modules,
    private readonly BlockManagerInterface $blocks,
    private readonly AccountInterface $account,
  ) {}

  /**
   * Lists available providers, including blocks with no reusable items.
   */
  public function providers(): array {
    $providers = $this->modules->invokeAll('visualizations_info');
    $this->modules->alter('visualizations_info', $providers);
    $available = [];
    foreach ($providers as $id => $info) {
      $info['block'] ??= $id;
      $definition = $this->blocks->getDefinition($info['block'], FALSE);
      if ($definition) {
        $available[$id] = $info + [
          'label' => $definition['admin_label'],
          'items' => [],
          'tags' => [],
        ];
      }
    }
    return $available;
  }

  /**
   * Returns approved choices grouped by provider for editor forms.
   */
  public function options(): array {
    $options = [];
    foreach ($this->providers() as $id => $provider) {
      foreach ($provider['items'] as $key => $item) {
        $options[(string) $provider['label']][$id . '/' . $key] = $item['label'];
      }
    }
    foreach ($options as &$group) {
      natcasesort($group);
    }
    return $options;
  }

  /**
   * Builds only registered items. Stored values cannot select arbitrary blocks.
   */
  public function render(string $reference, string $alternative, string $loading): array {
    [$id, $key] = array_pad(explode('/', $reference, 2), 2, '');
    $provider = $this->providers()[$id] ?? NULL;
    $item = $provider['items'][$key] ?? NULL;
    $metadata = (new CacheableMetadata())->setCacheTags($provider['tags'] ?? []);
    $output = ['fallback' => ['#plain_text' => $alternative]];
    if (!$provider) {
      // A newly enabled provider may restore this reference.
      $metadata->setCacheMaxAge(0);
    }
    if ($item && trim($alternative) !== '') {
      $block = $this->blocks->createInstance($provider['block'], [
        'alternative' => $alternative,
        'loading' => in_array($loading, ['request', 'immediate'], TRUE) ? $loading : 'inherit',
      ] + $item['configuration']);
      $access = $block->access($this->account, TRUE);
      $metadata->addCacheableDependency($access)->addCacheableDependency($block);
      if ($access->isAllowed()) {
        $output = ['viewer' => $block->build()];
      }
      else {
        $output = [];
      }
    }
    $metadata->applyTo($output);
    return $output;
  }

}
