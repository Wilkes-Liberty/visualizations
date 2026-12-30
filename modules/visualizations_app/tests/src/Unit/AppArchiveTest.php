<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations_app\Unit;

use Drupal\visualizations_app\Package\AppArchive;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Exercises ZIP inventory, scan integrity and application discovery.
 *
 * @group visualizations
 */
#[Group('visualizations')]
final class AppArchiveTest extends TestCase {

  /**
   * Private synthetic archives to remove after the test.
   */
  private array $paths = [];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ($this->paths as $path) {
      if (is_file($path)) {
        unlink($path);
      }
    }
    parent::tearDown();
  }

  /**
   * Creates a ZIP independently of the inventory service.
   */
  private function archive(array $files, bool $link = FALSE): string {
    $path = tempnam(sys_get_temp_dir(), 'app-');
    $this->paths[] = $path;
    $zip = new \ZipArchive();
    $this->assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
    foreach ($files as $name => $data) {
      if ($data === NULL) {
        $zip->addEmptyDir($name);
      }
      else {
        $zip->addFromString($name, $data);
      }
    }
    if ($link) {
      $zip->setExternalAttributesIndex(0, \ZipArchive::OPSYS_UNIX, 0120777 << 16);
    }
    $this->assertTrue($zip->close());
    return $path;
  }

  /**
   * Preserves names and empty files while checking each nonempty snapshot.
   */
  public function testInventory(): void {
    $files = [
      'Demo/' => NULL,
      'Demo/view.html' => '<div id="chart"></div>',
      'Demo/view.js' => 'fetch("series.json");',
      'Demo/series.json' => '[1,2]',
      'Demo/assets/' => NULL,
      'Demo/assets/title..v2.woff2' => 'font',
      'Demo/assets/sample.stl' => '',
    ];
    for ($i = 0; $i < 150; $i++) {
      $files["Demo/assets/shape $i.obj"] = "o shell$i\n";
    }
    $path = $this->archive($files);
    $scans = [];
    $result = AppArchive::inspect($path, function (string $temporary, string $name) use ($files, &$scans): bool {
      $this->assertSame($files[$name], file_get_contents($temporary));
      $this->assertSame(0400, fileperms($temporary) & 0777);
      $this->assertArrayNotHasKey($name, $scans);
      $scans[$name] = $temporary;
      return TRUE;
    });
    $this->assertSame(hash_file('sha256', $path), $result['digest']);
    $this->assertSame(array_keys(array_filter($files, 'is_string')), $result['entries']);
    $this->assertSame(array_keys(array_filter($files)), array_keys($scans));
    $this->assertSame(2, $result['directories']);
    $this->assertSame(strlen(implode('', $files)), $result['bytes']);
    $this->assertSame(['Demo/view.html'], $result['pages']);
    $this->assertSame('Demo/view.html', $result['start']);
    $this->assertSame('Demo/view.js', $result['script']);
    $this->assertStringContainsString('sample.stl', implode(' ', $result['warnings']));
    foreach ($scans as $temporary) {
      $this->assertFileDoesNotExist($temporary);
    }
  }

  /**
   * A single nested index wins. Distinct choices require a reviewer.
   */
  public function testEntryChoice(): void {
    $files = [
      'site/help.htm' => '<p>Help</p>',
      'site/index.html' => '<script src="./index.js?v=1"></script>',
      'site/index.js' => 'let ready = true;',
    ];
    $scan = static fn(): bool => TRUE;
    $result = AppArchive::inspect($this->archive($files), $scan);
    $this->assertSame('site/index.html', $result['start']);
    $this->assertSame('', $result['script']);
    $this->assertSame([], $result['warnings']);
    $files['other/index.html'] = '<p>Other</p>';
    $result = AppArchive::inspect($this->archive($files), $scan);
    $this->assertSame('', $result['start']);
    $this->assertSame('', $result['script']);
    $this->assertCount(3, $result['pages']);
    $this->assertNotEmpty($result['warnings']);
    $result = AppArchive::inspect($this->archive([
      'app.html' => '<!DOCTYPE html><html></html>',
      'app.js' => 'let a;',
    ]), $scan);
    $this->assertSame('', $result['script']);
  }

  /**
   * Finds static dependencies without retaining URL secrets or making requests.
   */
  public function testReview(): void {
    $path = $this->archive([
      'demo/start.html' => '<link href="./assets/a.css"><img src="lost.png?key=hidden"><script src="//static.example.org/code.js"></script>',
      'demo/assets/a.css' => 'body { background: url(../paper.png) }',
      'demo/paper.png' => 'image',
      'demo/a.js' => 'import "./missing.mjs"; fetch("https://reader:token@api.example.org:8443/data?q=hidden");',
      'demo/module.mjs' => 'fetch("https://api.example.org:8443/test")',
    ]);
    $result = AppArchive::inspect($path, static fn(): bool => TRUE);
    $this->assertSame(['https://api.example.org:8443', 'https://static.example.org'], $result['external']);
    $warnings = implode(' ', $result['warnings']);
    $this->assertStringContainsString('demo/lost.png', $warnings);
    $this->assertStringContainsString('demo/missing.mjs', $warnings);
    $this->assertStringNotContainsString('paper.png', $warnings);
    $this->assertStringNotContainsString('hidden', $warnings);
    $this->assertStringNotContainsString('token', $warnings);
  }

  /**
   * Suggests one safe literal folder only for the selected startup script.
   */
  public function testAssetBase(): void {
    $scan = static fn(): bool => TRUE;
    $page = ['tour/index.html' => '<div>Tour</div>'];
    $script = ['tour/index.js' => 'const basePath = "/gallery/demo-v2/";'];
    $result = AppArchive::inspect($this->archive($page + $script), $scan);
    $this->assertSame('/gallery/demo-v2/', $result['mount']);
    $linked = [
      'index.html' => '<script src="app.js"></script>',
      'app.js' => "export const ASSET_BASE = '/static/';",
    ];
    $result = AppArchive::inspect($this->archive($linked), $scan);
    $this->assertSame('/static/', $result['mount']);
    $this->assertSame('', $result['script']);
    foreach ([
      $page + $script + ['gallery/demo-v2/asset.js' => 'let a;'],
      $page + $script + ['other/index.html' => 'Other'],
      $page + $script + ['shared.js' => 'let assetRoot = "/shared/";'],
      $page + ['tour/other.js' => 'const basePath = "/unused/";'],
      $page + ['tour/index.js' => 'const basePath = "/one/";var assetPath="/two/";'],
      $page + ['tour/index.js' => 'let basePath = "/one/" + next;'],
      $page + ['tour/index.js' => 'const endpoint = "/service/";'],
      $page + ['tour/index.js' => '// const basePath = "/comment/";'],
      $page + ['tour/index.js' => 'const basePath = `/assets/${version}/`;'],
    ] as $files) {
      $result = AppArchive::inspect($this->archive($files), $scan);
      $this->assertSame('', $result['mount']);
    }
    $invalid = [
      '/',
      'relative/',
      '//example.org/',
      '/../',
      '/a/./',
      '/.hidden/',
      '/a//b/',
      '/a/%2e/',
      '/data/?key/',
      '/short',
      '/' . str_repeat('a', 511) . '/',
    ];
    foreach ($invalid as $path) {
      $files = $page + ['tour/index.js' => "const basePath = '$path';"];
      $result = AppArchive::inspect($this->archive($files), $scan);
      $this->assertSame('', $result['mount']);
    }
  }

  /**
   * Helps reviewers request a corrected copy without changing the source.
   */
  public function testUnsupportedContent(): void {
    foreach (['bundle/notes.exe' => 'file', 'files/nested.bin' => "PK\x03\x04more"] as $file => $data) {
      $path = $this->archive(['index.html' => 'Page', $file => $data]);
      $hash = hash_file('sha256', $path);
      try {
        AppArchive::inspect($path, static fn(): bool => TRUE);
        $this->fail('Unsupported content must fail inspection.');
      }
      catch (\InvalidArgumentException $exception) {
        $this->assertStringContainsString($file, $exception->getMessage());
        $this->assertStringContainsString('Keep the original ZIP', $exception->getMessage());
        $this->assertSame($hash, hash_file('sha256', $path));
      }
    }
  }

  /**
   * Refuses unsafe aliases, link targets, containers and unsupported types.
   */
  public function testRejections(): void {
    $page = ['index.html' => '<p>Test</p>'];
    $invalid = [
      ['empty.html' => ''],
      ['app.js' => 'let a;'],
      $page + ['../item.css' => 'a'],
      $page + ['folder/../item.css' => 'a'],
      $page + ['a//b.css' => 'a'],
      $page + ['a\\b.css' => 'a'],
      $page + ['folder/%2e%2e/a.css' => 'a'],
      $page + ['.private/settings.js' => 'a'],
      $page + ['/item.js' => 'a'],
      $page + ['C:/file.txt' => 'a'],
      $page + ['INDEX.HTML' => 'a'],
      $page + ['data.txt/a.json' => 'a', 'data.txt' => 'a'],
      $page + ['dir/a.json' => 'a', 'DIR/b.json' => 'b'],
      $page + ['index.html/a.json' => 'a'],
      $page + ['con.js' => 'a'],
      $page + ['script.php' => 'a'],
      $page + ['nested.bin' => "PK\x03\x04more"],
      $page + ['size.txt' => str_repeat('z', 250000)],
    ];
    $invalid[] = $page;
    foreach ($invalid as $i => $files) {
      try {
        $path = $this->archive($files, $i === array_key_last($invalid));
        AppArchive::inspect($path, static fn(): bool => TRUE);
        $this->fail("Unexpected acceptance of case $i");
      }
      catch (\InvalidArgumentException $exception) {
        $this->assertNotSame('', $exception->getMessage());
      }
    }
  }

  /**
   * Refuses failed, unavailable, inconclusive and changed scans.
   */
  public function testScanner(): void {
    $path = $this->archive(['index.html' => '<p>Test</p>']);
    foreach (['failed', 'exception', 'changed', 'inconclusive'] as $failure) {
      /** @var \ArrayObject<int, string> $snapshots */
      $snapshots = new \ArrayObject();
      try {
        AppArchive::inspect($path, static function (string $temporary) use ($snapshots, $failure): ?bool {
          $snapshots[] = $temporary;
          if ($failure === 'changed') {
            chmod($temporary, 0600);
            file_put_contents($temporary, 'changed');
            return TRUE;
          }
          if ($failure === 'exception') {
            throw new \RuntimeException('Private scanner message');
          }
          return $failure === 'failed' ? FALSE : NULL;
        });
        $this->fail('An unchecked file must not pass.');
      }
      catch (\InvalidArgumentException $exception) {
        $this->assertStringNotContainsString('Private scanner', $exception->getMessage());
        $this->assertCount(1, $snapshots);
        $this->assertFileDoesNotExist($snapshots[0]);
      }
    }
  }

  /**
   * Refuses an oversized directory, partial upload or stream wrapper early.
   */
  public function testEnvelope(): void {
    $files = ['start.html' => 'Page'];
    $short = $this->archive($files);
    file_put_contents($short, substr(file_get_contents($short), 0, -1));
    for ($i = 0; $i < 1024; $i++) {
      $files["folder/$i.txt"] = '';
    }
    $scans = 0;
    foreach ([$this->archive($files), $short, 'private://package.zip'] as $path) {
      try {
        AppArchive::inspect($path, static function () use (&$scans): bool {
          ++$scans;
          return TRUE;
        });
        $this->fail('An invalid package reached the scanner.');
      }
      catch (\InvalidArgumentException $exception) {
        $this->assertNotSame('', $exception->getMessage());
      }
    }
    $this->assertSame(0, $scans);
  }

  /**
   * Replacement of the original upload invalidates a successful scan.
   */
  public function testReplacedSource(): void {
    $path = $this->archive(['index.html' => '<p>First</p>']);
    $replacement = $this->archive(['index.html' => '<p>Other</p>']);
    $this->expectException(\InvalidArgumentException::class);
    AppArchive::inspect($path, static function () use ($replacement, $path): bool {
      return copy($replacement, $path);
    });
  }

  /**
   * The application host must never guess unknown content types.
   */
  public function testContentTypes(): void {
    $this->assertSame('text/html', AppArchive::contentType('page.HTML'));
    $this->assertSame('text/javascript', AppArchive::contentType('modules/entry.mjs'));
    $this->assertSame('model/gltf-binary', AppArchive::contentType('model.glb'));
    $this->assertSame('font/woff2', AppArchive::contentType('body.woff2'));
    $this->expectException(\InvalidArgumentException::class);
    AppArchive::contentType('test.php');
  }

}
