<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks that example providers attach one library each and skip empty pages.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class LifecycleProviderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'media',
    'node',
    'block',
    'layout_discovery',
    'layout_builder',
    'visualizations',
    'visualizations_lifecycle_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
  }

  /**
   * Empty markup never attaches a viewer. Each provider library is distinct.
   */
  public function testLibrariesFollowPlacements(): void {
    $catalog = $this->container->get('visualizations.catalog');
    $options = $catalog->options();
    $this->assertSame('Alpha sample', (string) $options['Lifecycle alpha']['lifecycle_alpha/sample']);
    $this->assertSame('Beta sample', (string) $options['Lifecycle beta']['lifecycle_beta/sample']);

    $empty = $catalog->render('lifecycle_alpha/sample', '', 'request');
    $this->assertSame('', $empty['fallback']['#plain_text']);
    $this->assertArrayNotHasKey('#attached', $empty['fallback']);

    $alpha = $catalog->render('lifecycle_alpha/sample', 'Alpha summary.', 'request');
    $this->assertSame(
      ['visualizations_lifecycle_test/alpha'],
      $alpha['viewer']['#attached']['library'],
    );
    $this->assertSame(
      'request',
      $alpha['viewer']['viewer']['#attributes']['data-loading'],
    );
    $html = (string) $this->container->get('renderer')->renderRoot($alpha);
    $this->assertStringContainsString('Alpha summary.', $html);
    $this->assertStringContainsString('data-lifecycle-viewer="alpha"', $html);
    $this->assertStringNotContainsString('data-lifecycle-viewer="beta"', $html);
    $this->assertStringNotContainsString('<script', $html);
    $this->assertStringContainsString('hidden', $html);

    $beta = $catalog->render('lifecycle_beta/sample', 'Beta summary.', 'immediate');
    $this->assertSame(
      ['visualizations_lifecycle_test/beta'],
      $beta['viewer']['#attached']['library'],
    );
    $this->assertSame(
      'immediate',
      $beta['viewer']['viewer']['#attributes']['data-loading'],
    );

    $failed = $this->container->get('state');
    $failed->set('visualizations_lifecycle_test.fail', ['alpha']);
    $broken = $this->container->get('plugin.manager.block')
      ->createInstance('lifecycle_alpha', [
        'alternative' => 'Alpha summary.',
      ])
      ->build();
    $this->assertSame(
      base_path() . 'visualizations-lifecycle-test/missing.js',
      $broken['viewer']['#attributes']['data-engine'],
    );
  }

}
