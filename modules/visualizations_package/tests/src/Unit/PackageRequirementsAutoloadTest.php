<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_package\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Guards the pre-install require_once for PackageRequirements.
 *
 * @group visualizations_package
 */
#[Group('visualizations_package')]
final class PackageRequirementsAutoloadTest extends TestCase {

  /**
   * Drupal 11 loads only Install/Requirements PHP files before enable.
   */
  public function testRequirementsFileLoadsSiblingPackageRequirements(): void {
    $file = dirname(__DIR__, 3) . '/src/Install/Requirements/VisualizationsPackageRequirements.php';
    $this->assertFileExists($file);
    $source = file_get_contents($file);
    $this->assertNotFalse($source);
    $this->assertStringContainsString("/PackageRequirements.php'", $source);
    $this->assertStringContainsString('require_once', $source);
  }

}
