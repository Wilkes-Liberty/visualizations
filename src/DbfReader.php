<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Parses a bounded dBASE III table from a local, already-scanned file.
 *
 * Shapefile attributes are dBASE III without memos. The reader refuses other
 * versions, memo and binary field types, stream wrappers and symbolic links
 * so a malformed or hostile file cannot allocate unbounded memory.
 */
final class DbfReader implements DbfReaderInterface {

  /**
   * Field types that can be shown as plain text in an HTML table.
   */
  private const TYPES = ['C', 'D', 'F', 'L', 'N'];

  /**
   * Code-page labels mapped to mbstring encodings.
   *
   * Unknown labels fail closed instead of guessing a single-byte page.
   */
  private const ENCODINGS = [
    'UTF-8' => 'UTF-8',
    'UTF8' => 'UTF-8',
    'US-ASCII' => 'ASCII',
    'ASCII' => 'ASCII',
    'ISO-8859-1' => 'ISO-8859-1',
    'ISO8859-1' => 'ISO-8859-1',
    'ISO88591' => 'ISO-8859-1',
    'LATIN1' => 'ISO-8859-1',
    'WINDOWS-1252' => 'Windows-1252',
    'CP1252' => 'Windows-1252',
    'ANSI' => 'Windows-1252',
  ];

  /**
   * Constructs the reader with configured bounds.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function describe(string $path, ?string $encoding = NULL): array {
    return $this->parse($path, $encoding, FALSE, [])['fields'];
  }

  /**
   * {@inheritdoc}
   */
  public function read(string $path, array $columns, ?string $encoding = NULL): DbfTable {
    if ($columns === []) {
      throw new MalformedDbfException('Select at least one attribute field.');
    }
    $parsed = $this->parse($path, $encoding, TRUE, $columns);
    return new DbfTable($parsed['fields'], $parsed['rows']);
  }

  /**
   * Opens a local file, validates the header and optionally loads rows.
   *
   * @param string $path
   *   Absolute local path.
   * @param string|null $encoding
   *   Declared code page, or NULL for UTF-8.
   * @param bool $loadRows
   *   TRUE to decode non-deleted records.
   * @param list<string> $columns
   *   Selected field names when loading rows.
   *
   * @return array{fields: list<array{name: string, type: string, length: int}>, rows: list<array<string, string>>}
   *   Descriptors and optional rows.
   */
  private function parse(string $path, ?string $encoding, bool $loadRows, array $columns): array {
    $limits = $this->limits();
    $charset = $this->charset($encoding);
    if (str_contains($path, '://') || is_link($path) || !is_file($path) || !is_readable($path)) {
      throw new MalformedDbfException('The attribute table is not a readable local file.');
    }
    $handle = fopen($path, 'rb');
    if ($handle === FALSE) {
      throw new MalformedDbfException('The attribute table could not be opened.');
    }
    try {
      $stat = fstat($handle);
      if ($stat === FALSE || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] < 33) {
        throw new MalformedDbfException('The attribute table is not a regular file.');
      }
      if ($stat['size'] > $limits['bytes']) {
        throw new DbfLimitException('The attribute table exceeds the configured size limit.');
      }
      $header = $this->bytes($handle, 32);
      $structure = unpack('Cversion/Cyear/Cmonth/Cday/Vcount/vheader/vrow', $header);
      if ($structure === FALSE || $structure['version'] !== 3 || $structure['header'] < 33
        || ($structure['header'] - 33) % 32 !== 0 || $structure['row'] < 1) {
        throw new MalformedDbfException('The attribute table is not a dBASE III file.');
      }
      if ($loadRows && $structure['count'] > $limits['rows']) {
        throw new DbfLimitException('The attribute table exceeds the configured row limit.');
      }
      $fieldCount = intdiv($structure['header'] - 33, 32);
      if ($fieldCount < 1) {
        throw new MalformedDbfException('The attribute table has no fields.');
      }
      if ($fieldCount > $limits['columns']) {
        throw new DbfLimitException('The attribute table exceeds the configured column limit.');
      }
      $required = $structure['header'] + $structure['row'] * $structure['count'];
      if ($stat['size'] < $required || $stat['size'] > $required + 1) {
        throw new MalformedDbfException('The attribute table is truncated or has extra data.');
      }
      $fields = [];
      $names = [];
      $rowBytes = 1;
      for ($index = 0; $index < $fieldCount; $index++) {
        $descriptor = $this->bytes($handle, 32);
        $name = rtrim(substr($descriptor, 0, 11), "\0");
        $type = $descriptor[11];
        $length = ord($descriptor[16]);
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,9}$/D', $name) || isset($names[$name])) {
          throw new MalformedDbfException('The attribute table has an invalid or duplicate field name.');
        }
        if (!in_array($type, self::TYPES, TRUE) || $length < 1 || $length > $limits['length']) {
          throw new MalformedDbfException('The attribute table has an unsupported field.');
        }
        if (($type === 'D' && $length !== 8) || ($type === 'L' && $length !== 1)) {
          throw new MalformedDbfException('The attribute table has an invalid field length.');
        }
        $names[$name] = TRUE;
        $fields[] = ['name' => $name, 'type' => $type, 'length' => $length];
        $rowBytes += $length;
      }
      if ($rowBytes !== $structure['row'] || $this->bytes($handle, 1) !== "\r") {
        throw new MalformedDbfException('The attribute field sizes do not match its records.');
      }
      $selected = $this->selected($fields, $columns, $loadRows);
      $rows = [];
      if ($loadRows) {
        for ($record = 0; $record < $structure['count']; $record++) {
          $flag = $this->bytes($handle, 1);
          $data = $this->bytes($handle, $structure['row'] - 1);
          if ($flag === '*') {
            continue;
          }
          if ($flag !== ' ') {
            throw new MalformedDbfException('The attribute table contains an invalid record.');
          }
          // Decode every packed field so a subset of columns keeps its offsets.
          $values = $this->record($fields, $data, $charset);
          $row = [];
          foreach ($selected as $field) {
            $row[$field['name']] = $values[$field['name']];
          }
          $rows[] = $row;
        }
        if ($stat['size'] > $required && $this->bytes($handle, 1) !== "\x1a") {
          throw new MalformedDbfException('The attribute table has an invalid terminator.');
        }
      }
      return ['fields' => $selected, 'rows' => $rows];
    }
    finally {
      fclose($handle);
    }
  }

  /**
   * Restricts descriptors to the author-selected names, in that order.
   *
   * @param list<array{name: string, type: string, length: int}> $fields
   *   All file fields.
   * @param list<string> $columns
   *   Selected names.
   * @param bool $required
   *   TRUE when a non-empty selection is required.
   *
   * @return list<array{name: string, type: string, length: int}>
   *   Selected descriptors, or all fields when not loading rows.
   */
  private function selected(array $fields, array $columns, bool $required): array {
    if (!$required) {
      return $fields;
    }
    $byName = [];
    foreach ($fields as $field) {
      $byName[$field['name']] = $field;
    }
    $selected = [];
    $seen = [];
    foreach ($columns as $name) {
      if ($name === '' || isset($seen[$name]) || !isset($byName[$name])) {
        throw new MalformedDbfException('A selected field is not in the attribute table.');
      }
      $seen[$name] = TRUE;
      $selected[] = $byName[$name];
    }
    return $selected;
  }

  /**
   * Decodes one record into UTF-8 strings keyed by field name.
   *
   * @param list<array{name: string, type: string, length: int}> $fields
   *   Selected fields.
   * @param string $data
   *   Packed field bytes without the deletion flag.
   * @param string $charset
   *   Mbstring encoding name.
   *
   * @return array<string, string>
   *   Values keyed by field name.
   */
  private function record(array $fields, string $data, string $charset): array {
    $offset = 0;
    $row = [];
    foreach ($fields as $field) {
      $raw = substr($data, $offset, $field['length']);
      if (strlen($raw) !== $field['length']) {
        throw new MalformedDbfException('The attribute table contains a truncated record.');
      }
      $row[$field['name']] = $this->decode($field['type'], $raw, $charset);
      $offset += $field['length'];
    }
    return $row;
  }

  /**
   * Converts one field value to a display string.
   */
  private function decode(string $type, string $raw, string $charset): string {
    return match ($type) {
      'C' => $this->character($raw, $charset),
      'N', 'F' => $this->number($raw, $charset),
      'D' => $this->date($raw),
      'L' => $this->logical($raw),
      default => throw new MalformedDbfException('The attribute table has an unsupported field.'),
    };
  }

  /**
   * Trims a character field and transcodes it to UTF-8.
   */
  private function character(string $raw, string $charset): string {
    if (str_contains($raw, "\0")) {
      throw new MalformedDbfException('The attribute table contains a NUL in a text field.');
    }
    return rtrim($this->transcode($raw, $charset), ' ');
  }

  /**
   * Accepts an empty or numeric value without interpreting a locale.
   */
  private function number(string $raw, string $charset): string {
    $value = trim($this->transcode($raw, $charset));
    if ($value === '') {
      return '';
    }
    if (!is_numeric($value)) {
      throw new MalformedDbfException('The attribute table contains a non-numeric value.');
    }
    return $value;
  }

  /**
   * Accepts YYYYMMDD or an empty date.
   */
  private function date(string $raw): string {
    $value = trim($raw);
    if ($value === '') {
      return '';
    }
    if (!preg_match('/^[0-9]{8}$/D', $value)) {
      throw new MalformedDbfException('The attribute table contains an invalid date.');
    }
    return substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2);
  }

  /**
   * Maps dBASE logical bytes to yes, no or an empty cell.
   */
  private function logical(string $raw): string {
    return match ($raw) {
      'T', 't', 'Y', 'y' => 'Yes',
      'F', 'f', 'N', 'n' => 'No',
      ' ', '?' => '',
      default => throw new MalformedDbfException('The attribute table contains an invalid logical value.'),
    };
  }

  /**
   * Converts a raw field to UTF-8 using a declared, allow-listed encoding.
   */
  private function transcode(string $raw, string $charset): string {
    if ($charset === 'UTF-8' || $charset === 'ASCII') {
      if (!mb_check_encoding($raw, 'UTF-8')) {
        throw new MalformedDbfException('The attribute value is not valid UTF-8.');
      }
      if ($charset === 'ASCII' && preg_match('/[^\x00-\x7F]/', $raw)) {
        throw new MalformedDbfException('The attribute value is not ASCII.');
      }
      return $raw;
    }
    $converted = mb_convert_encoding($raw, 'UTF-8', $charset);
    if (!is_string($converted)) {
      throw new MalformedDbfException('The attribute value could not be converted.');
    }
    return $converted;
  }

  /**
   * Resolves a CPG label or requires UTF-8 when none was declared.
   */
  private function charset(?string $encoding): string {
    if ($encoding === NULL || trim($encoding) === '') {
      return 'UTF-8';
    }
    $normalized = strtoupper(str_replace([' ', '_'], '', trim($encoding)));
    foreach (self::ENCODINGS as $label => $charset) {
      if ($normalized === strtoupper(str_replace([' ', '_'], '', $label))) {
        return $charset;
      }
    }
    throw new MalformedDbfException('The attribute table uses an unsupported encoding.');
  }

  /**
   * Reads exactly the requested number of bytes.
   *
   * @param resource $handle
   *   Open file handle.
   * @param int $count
   *   Number of bytes to read.
   *
   * @phpstan-impure
   */
  private function bytes($handle, int $count): string {
    if ($count === 0) {
      return '';
    }
    $bytes = fread($handle, $count);
    if (!is_string($bytes) || strlen($bytes) !== $count) {
      throw new MalformedDbfException('The attribute table ended unexpectedly.');
    }
    return $bytes;
  }

  /**
   * Returns positive bounds from configuration, with safe defaults.
   *
   * @return array{rows: int, columns: int, length: int, bytes: int}
   *   Maximum records, fields, field length and file size.
   */
  private function limits(): array {
    $config = $this->configFactory->get('visualizations.attribute_table.settings');
    return [
      'rows' => max(1, (int) ($config->get('max_rows') ?? 500)),
      'columns' => max(1, (int) ($config->get('max_columns') ?? 32)),
      'length' => max(1, min(254, (int) ($config->get('max_field_length') ?? 254))),
      'bytes' => max(33, (int) ($config->get('max_file_bytes') ?? 1048576)),
    ];
  }

}
