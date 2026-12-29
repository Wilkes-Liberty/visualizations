<?php

declare(strict_types=1);

namespace Drupal\visualizations;

/**
 * Bounded attribute rows ready to render as an accessible table.
 */
final class DbfTable {

  /**
   * Constructs a table of selected fields.
   *
   * @param list<array{name: string, type: string, length: int}> $fields
   *   Selected field descriptors in display order.
   * @param list<array<string, string>> $rows
   *   Non-deleted records keyed by field name.
   */
  public function __construct(
    public readonly array $fields,
    public readonly array $rows,
  ) {}

}
