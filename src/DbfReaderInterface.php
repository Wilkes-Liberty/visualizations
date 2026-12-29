<?php

declare(strict_types=1);

namespace Drupal\visualizations;

/**
 * Reads attribute fields from an already-scanned dBASE III DBF file.
 *
 * Callers must scan the file before invoking this service. The reader does
 * not extract ZIP members, contact a portal or publish content. Paths are
 * local files only: stream wrappers, links and oversized or malformed
 * headers fail closed.
 */
interface DbfReaderInterface {

  /**
   * Returns field descriptors without loading row values.
   *
   * @param string $path
   *   Absolute local path of a scanned DBF file.
   * @param string|null $encoding
   *   Declared code page from a CPG file, or NULL to require UTF-8.
   *
   * @return list<array{name: string, type: string, length: int}>
   *   Fields in file order.
   *
   * @throws \Drupal\visualizations\MalformedDbfException
   *   The file is not a bounded dBASE III table.
   * @throws \Drupal\visualizations\DbfLimitException
   *   A configured column or field-length bound was exceeded.
   */
  public function describe(string $path, ?string $encoding = NULL): array;

  /**
   * Returns selected columns as UTF-8 strings.
   *
   * @param string $path
   *   Absolute local path of a scanned DBF file.
   * @param list<string> $columns
   *   Field names the author selected, in display order.
   * @param string|null $encoding
   *   Declared code page from a CPG file, or NULL to require UTF-8.
   *
   * @return \Drupal\visualizations\DbfTable
   *   Selected fields and non-deleted rows.
   *
   * @throws \Drupal\visualizations\MalformedDbfException
   *   The file is malformed, a column is missing, or a value cannot be decoded.
   * @throws \Drupal\visualizations\DbfLimitException
   *   A configured row, column, field-length or file-size bound was exceeded.
   */
  public function read(string $path, array $columns, ?string $encoding = NULL): DbfTable;

}
