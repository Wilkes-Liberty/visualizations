<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_mcp\Kernel;

use Drupal\user\Entity\User;
use Drupal\mcp_sentinel\Value\McpPrincipalContext;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies catalog and invocation decisions for a non-admin account.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class GovernedReadTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'filter', 'text', 'file', 'node',
    'serialization', 'jsonapi', 'tool', 'key', 'image', 'options',
    'path_alias', 'consumers', 'simple_oauth', 'encrypt', 'audit_chain',
    'mcp_sentinel', 'block', 'layout_discovery', 'layout_builder', 'media', 'visualizations', 'visualizations_mcp',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!class_exists(McpPrincipalContext::class)) {
      $this->markTestSkipped('The optional MCP Sentinel integration is absent.');
    }
    parent::setUp();
  }

  /**
   * Fail closed before and after a successful read, even on direct execution.
   */
  public function testRead(): void {
    $this->installSchema('audit_chain', ['audit_chain_log', 'audit_chain_mutex']);
    $this->container->get('database')->insert('audit_chain_mutex')
      ->fields(['id' => 1, 'locked' => 1])->execute();
    $this->installSchema('mcp_sentinel', [
      'mcp_sentinel_tenant_resource',
      'mcp_sentinel_kill_block',
      'mcp_sentinel_operator_binding',
      'mcp_sentinel_content_locks',
    ]);
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user', 'field', 'mcp_sentinel']);
    User::create(['uid' => 1, 'name' => 'root', 'status' => 1])->save();
    $role = Role::load('mcp_api') ?? Role::create(['id' => 'mcp_api', 'label' => 'MCP API']);
    $role->grantPermission('access mcp sentinel context')
      ->grantPermission('access content')
      ->save();
    $this->config('mcp_sentinel.settings')->set('governed_role_fallback', TRUE)->save();
    $inputs = [];
    $this->setUpCurrentUser(['roles' => ['mcp_api']]);
    $stack = $this->container->get('request_stack');
    $request = $stack->getCurrentRequest()->duplicate();
    $request->attributes->set(McpPrincipalContext::FIXTURE_ATTRIBUTE, TRUE);
    $request->attributes->set(McpPrincipalContext::CLAIMS_ATTRIBUTE, [
      'iss' => 'https://idp.example/realms/agents',
      'sub' => 'reader',
      'azp' => 'local-test',
      'tenant' => 'test',
    ]);
    $stack->push($request);
    $this->denied($inputs);
    $role->grantPermission('use visualizations mcp')->save();
    $this->denied($inputs);
    $role->grantPermission('access visualization reports')->save();
    $tool = $this->tool($inputs);
    $account = $this->container->get('current_user');
    $this->assertTrue($tool->discoveryAccess($account)->isAllowed());
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $result = $tool->getResult()->getContextValues();
    $this->assertFalse($result['_mcp_sentinel_untrusted_read']['instructions']);
    $this->assertStringNotContainsString('sensitive', json_encode($result, JSON_THROW_ON_ERROR));
    $this->assertContains('visualizations_media', array_column($result['providers'], 'provider'));
    $this->assertFalse($result['limited']);
    $role->revokePermission('use visualizations mcp')->save();
    $this->denied($inputs);
    $role->grantPermission('use visualizations mcp')->save();
    $profiles = $this->container->get('entity_type.manager')->getStorage('mcp_policy_profile');
    $policy = $this->config('mcp_sentinel.mcp_policy_profile.default');
    $policy->set('allow_read', FALSE)->save();
    $profiles->resetCache();
    $this->denied($inputs);
    $policy->set('allow_read', TRUE)->save();
    $profiles->resetCache();
    $this->config('mcp_sentinel.settings')->set('audit_enabled', FALSE)->save();
    $this->denied($inputs);
    $this->config('mcp_sentinel.settings')->set('audit_enabled', TRUE)->save();
    $account->setAccount(new AnonymousUserSession());
    $this->denied($inputs);
  }

  /**
   * A denied call must leave no report in the result.
   */
  private function denied(array $inputs): void {
    $tool = $this->tool($inputs);
    $this->assertFalse($tool->discoveryAccess($this->container->get('current_user'))->isAllowed());
    $this->assertFalse($tool->access());
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertEmpty($tool->getResult()->getContextValues());
  }

  /**
   * Creates a new call without passing an identity in the input.
   */
  private function tool(array $inputs): object {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('visualizations_list_providers');
    foreach ($inputs as $name => $value) {
      $tool->setInputValue($name, $value);
    }
    return $tool;
  }

}
