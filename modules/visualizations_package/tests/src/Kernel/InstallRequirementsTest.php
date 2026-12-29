<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\Kernel;

use Composer\Autoload\ClassLoader;
use Drupal\Core\Extension\Extension;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Loads package install requirements without the module PSR-4 namespace.
 *
 * Drupal 11.2+ and Drush require() the Install\Requirements class and the
 * .install file before the module is enabled. PHPUnit registers every
 * discovered module namespace, so tests drop that mapping to match install.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
#[RunTestsInSeparateProcesses]
final class InstallRequirementsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * Install-time checks run before visualizations_package is autoloaded.
   */
  public function testInstallRequirementsLoadSharedClass(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('visualizations_package'));
    include_once $this->root . '/core/includes/install.inc';
    $extension = $this->container->get('extension.list.module')->get('visualizations_package');
    $this->withoutPackageNamespace(function () use ($extension): void {
      $this->assertIsArray($this->installRequirements($extension));
    });
  }

  /**
   * Enabling the package registers the import route when dependencies exist.
   */
  public function testEnablePackageRegistersImportRoute(): void {
    $list = $this->container->get('extension.list.module')->getList();
    foreach ([
      'visualizations',
      'upload_guard',
      'upload_guard_storage',
      'upload_guard_downloads',
      'content_moderation',
      'workflows',
    ] as $module) {
      if (!isset($list[$module])) {
        self::markTestSkipped('Package enable requires ' . $module);
      }
    }
    $this->withoutPackageNamespace(function (): void {
      include_once $this->root . '/core/includes/install.inc';
      $extension = $this->container->get('extension.list.module')->get('visualizations_package');
      $this->assertIsArray($this->installRequirements($extension));
    });
    $this->assertTrue($this->container->get('module_installer')->install([
      'visualizations_package',
    ]));
    $this->assertNotNull($this->container->get('router.route_provider')->getRouteByName('visualizations_package.import'));
    $this->assertTrue($this->container->get('module_installer')->uninstall([
      'visualizations_package',
    ]));
  }

  /**
   * Checks install requirements the way the running core version does.
   *
   * Core checks requirement classes from 11.2. Earlier versions call the
   * procedural hook from the .install file.
   */
  private function installRequirements(Extension $extension): array {
    if (function_exists('install_check_class_requirements')) {
      return install_check_class_requirements($extension);
    }
    require_once $this->root . '/' . $extension->getPath() . '/visualizations_package.install';
    return visualizations_package_requirements('install');
  }

  /**
   * Runs a callback without the package module PSR-4 mapping.
   *
   * @param callable(): void $callback
   *   Work that must not autoload visualizations_package classes.
   */
  private function withoutPackageNamespace(callable $callback): void {
    $key = 'Drupal\\visualizations_package\\';
    $removed = [];
    foreach (spl_autoload_functions() as $function) {
      if (!is_array($function) || !$function[0] instanceof ClassLoader) {
        continue;
      }
      $loader = $function[0];
      $prefixes = $loader->getPrefixesPsr4();
      if (!isset($prefixes[$key])) {
        continue;
      }
      $property = new \ReflectionProperty($loader, 'prefixDirsPsr4');
      $dirs = $property->getValue($loader);
      $removed[] = [$property, $loader, $dirs];
      unset($dirs[$key]);
      $property->setValue($loader, $dirs);
    }
    try {
      $callback();
    }
    finally {
      foreach ($removed as [$property, $loader, $dirs]) {
        $property->setValue($loader, $dirs);
      }
    }
  }

}
