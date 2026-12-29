<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\visualizations\DbfLimitException;
use Drupal\visualizations\DbfReaderInterface;
use Drupal\visualizations\MalformedDbfException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Refuses malformed DBF input and honours configured bounds.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class DbfReaderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'layout_discovery',
    'layout_builder',
    'visualizations',
  ];

  /**
   * Temporary files created for this test.
   *
   * @var list<string>
   */
  private array $files = [];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ($this->files as $path) {
      if (is_file($path)) {
        unlink($path);
      }
    }
    parent::tearDown();
  }

  /**
   * The shipped parks fixture exposes NAME and KIND for the two features.
   */
  public function testFixtureFieldsAndSubset(): void {
    $reader = $this->reader();
    $path = dirname(__DIR__, 2) . '/fixtures/parks.dbf';
    $fields = $reader->describe($path);
    $this->assertSame(['NAME', 'KIND'], array_column($fields, 'name'));
    $table = $reader->read($path, ['KIND']);
    $this->assertSame(['KIND'], array_column($table->fields, 'name'));
    $this->assertSame('Park', $table->rows[0]['KIND']);
    $this->assertSame('Lake', $table->rows[1]['KIND']);
    $this->assertArrayNotHasKey('NAME', $table->rows[0]);
  }

  /**
   * A truncated header never yields partial fields.
   */
  public function testTruncatedHeaderFailsClosed(): void {
    $this->expectException(MalformedDbfException::class);
    $this->reader()->describe($this->write('PK'));
  }

  /**
   * Memo field types are rejected instead of reading an external file.
   */
  public function testMemoFieldFailsClosed(): void {
    $bytes = $this->dbf(
      [['name' => 'NOTE', 'type' => 'M', 'length' => 10]],
      [['memo']],
    );
    $bytes[32 + 11] = 'M';
    $this->expectException(MalformedDbfException::class);
    $this->reader()->describe($this->write($bytes));
  }

  /**
   * Configured row limits apply when loading values, not when listing fields.
   */
  public function testRowLimitOnRead(): void {
    $this->config('visualizations.attribute_table.settings')->set('max_rows', 1)->save();
    $path = dirname(__DIR__, 2) . '/fixtures/parks.dbf';
    $this->assertCount(2, $this->reader()->describe($path));
    $this->expectException(DbfLimitException::class);
    $this->reader()->read($path, ['NAME']);
  }

  /**
   * Bytes that are not valid UTF-8 fail when no code page is declared.
   */
  public function testInvalidUtf8FailsClosed(): void {
    $path = $this->write($this->dbf(
      [['name' => 'NAME', 'type' => 'C', 'length' => 4]],
      [["\xC3\x28"]],
    ));
    $this->expectException(MalformedDbfException::class);
    $this->reader()->read($path, ['NAME']);
  }

  /**
   * An undeclared Windows-1252 label is not guessed.
   */
  public function testUnknownEncodingFailsClosed(): void {
    $path = $this->write($this->dbf(
      [['name' => 'NAME', 'type' => 'C', 'length' => 4]],
      [['Park']],
    ));
    $this->expectException(MalformedDbfException::class);
    $this->reader()->read($path, ['NAME'], 'Shift_JIS');
  }

  /**
   * Stream wrappers are refused even when they point at a real file.
   */
  public function testStreamWrapperFailsClosed(): void {
    $this->expectException(MalformedDbfException::class);
    $this->reader()->describe('file://' . dirname(__DIR__, 2) . '/fixtures/parks.dbf');
  }

  /**
   * Deleted records are omitted from the draft table.
   */
  public function testDeletedRowsOmitted(): void {
    $header = $this->dbf(
      [['name' => 'NAME', 'type' => 'C', 'length' => 4]],
      [['Keep'], ['Drop']],
    );
    $recordStart = 32 + 32 + 1;
    $header[$recordStart + 5] = '*';
    $table = $this->reader()->read($this->write($header), ['NAME']);
    $this->assertCount(1, $table->rows);
    $this->assertSame('Keep', $table->rows[0]['NAME']);
  }

  /**
   * Returns the reader service.
   */
  private function reader(): DbfReaderInterface {
    return $this->container->get('visualizations.dbf_reader');
  }

  /**
   * Writes bytes to a unique local file.
   */
  private function write(string $bytes): string {
    $path = tempnam(sys_get_temp_dir(), 'vdbf');
    $this->assertIsString($path);
    file_put_contents($path, $bytes);
    $this->files[] = $path;
    return $path;
  }

  /**
   * Builds a dBASE III table used to probe failure cases.
   *
   * @param list<array{name: string, type: string, length: int}> $fields
   *   Field descriptors.
   * @param list<list<string>> $rows
   *   Raw cell values in field order.
   */
  private function dbf(array $fields, array $rows): string {
    $recordLength = 1;
    foreach ($fields as $field) {
      $recordLength += $field['length'];
    }
    $headerLength = 32 + 32 * count($fields) + 1;
    $header = pack('C4Vvv', 3, 126, 1, 1, count($rows), $headerLength, $recordLength);
    $header .= str_repeat("\0", 20);
    foreach ($fields as $field) {
      $header .= str_pad($field['name'], 11, "\0") . $field['type'] . str_repeat("\0", 4) . chr($field['length']) . str_repeat("\0", 15);
    }
    $header .= "\r";
    $body = '';
    foreach ($rows as $row) {
      $body .= ' ';
      foreach ($fields as $index => $field) {
        $body .= str_pad(substr($row[$index], 0, $field['length']), $field['length'], ' ');
      }
    }
    return $header . $body . "\x1A";
  }

}
