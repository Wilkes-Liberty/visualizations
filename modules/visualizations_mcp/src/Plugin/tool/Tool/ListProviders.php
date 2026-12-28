<?php

declare(strict_types=1);

namespace Drupal\visualizations_mcp\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\mcp_sentinel\Plugin\tool\Tool\McpEntityToolTrait;
use Drupal\mcp_sentinel\Plugin\tool\Tool\McpGovernedToolBase;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\visualizations\Catalog;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a governed read for Visualizations.
 */
#[Tool(
  id: 'visualizations_list_providers',
  label: new TranslatableMarkup('Visualizations · list providers'),
  description: new TranslatableMarkup('List installed visualization provider identifiers and approved catalog counts. This does not authorize rendering.'),
  operation: ToolOperation::Read,
  permission: 'use visualizations mcp,access visualization reports',
  output_definitions: [
    'providers' => new ListOutputDefinition(
      new TranslatableMarkup('Providers'),
      new TranslatableMarkup('Installed providers.'),
      item_definition: new OutputDefinition(
        'map',
        new TranslatableMarkup('Provider'),
        new TranslatableMarkup('Provider and item count.'),
      ),
    ),
    'limited' => new OutputDefinition(
      'boolean',
      new TranslatableMarkup('Limited'),
      new TranslatableMarkup('Limited.'),
    ),
  ],
)]
final class ListProviders extends McpGovernedToolBase {

  use McpEntityToolTrait;

  /**
   * The catalog service.
   */
  protected Catalog $catalog;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->catalog = $container->get('visualizations.catalog');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkGovernedDiscoveryAccess(AccountInterface $account): AccessResultInterface {
    return $this->checkGovernedAccess([], $account);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkGovernedAccess(array $values, AccountInterface $account): AccessResultInterface {
    $profile = $this->governancePolicyResolver?->resolve($account);
    if (!$profile?->allowsRead()) {
      return AccessResult::forbidden()->setCacheMaxAge(0);
    }
    return AccessResult::allowedIfHasPermissions($account, [
      'use visualizations mcp',
      'access visualization reports',
    ])->setCacheMaxAge(0);
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $refusal = ExecutableResult::failure($this->t('This report is unavailable.'));
    try {
      // Direct Tool API execution can omit the discovery and access steps.
      if (!$this->checkAccess($values, $this->currentUser)) {
        return $refusal;
      }
      $profile = $this->governancePolicyResolver?->resolve($this->currentUser);
      if (!$profile || !$this->governanceExfiltrationGuard || !$this->governanceRateLimiter) {
        return $refusal;
      }
      if ($limited = $this->checkRateLimit($profile, $this->getPluginId())) {
        return $limited;
      }
      $report = $this->report();
      [$providers, $limited] = $this->governanceExfiltrationGuard->capResults($report['providers'], $profile);
      $report['providers'] = $providers;
      $report['limited'] = $report['limited'] || $limited;
      $size = strlen(json_encode($report, JSON_THROW_ON_ERROR));
      if ($size > 8192 || $this->governanceExfiltrationGuard->exceedsResponseSizeCap($size, $profile)) {
        return $refusal;
      }
      return ExecutableResult::success($this->t('Report available.'), $report);
    }
    catch (\Throwable $exception) {
      // Never relay the exception text, identifiers or source content.
      $this->logger->warning('Report unavailable (@type).', ['@type' => get_class($exception)]);
      return $refusal;
    }
  }

  /**
   * Returns only the approved report fields.
   */
  private function report(): array {
    $providers = [];
    foreach ($this->catalog->providers() as $id => $definition) {
      if (count($providers) >= 50) {
        return ['providers' => $providers, 'limited' => TRUE];
      }
      if (preg_match('/^[a-z][a-z0-9_]{0,63}$/D', (string) $id)) {
        $providers[] = [
          'provider' => $id,
          'items' => count($definition['items']),
        ];
      }
    }
    return ['providers' => $providers, 'limited' => FALSE];
  }

}
