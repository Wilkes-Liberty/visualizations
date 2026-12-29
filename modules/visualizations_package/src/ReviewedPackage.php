<?php

declare(strict_types=1);

namespace Drupal\visualizations_package;

use Drupal\visualizations\DbfLimitException;
use Drupal\visualizations\DbfReaderInterface;
use Drupal\visualizations\MalformedDbfException;

/**
 * Adds DBF field names to an already-scanned shapefile review.
 *
 * ZIP extraction and malware scanning stay in Upload Guard. This adapter
 * only reads staged local paths the inspector already accepted.
 */
final class ReviewedPackage {

  /**
   * Constructs the review adapter.
   */
  public function __construct(
    private readonly DbfReaderInterface $dbfReader,
  ) {}

  /**
   * Collects package metadata and, when present, DBF field names.
   *
   * Field listing failures do not block a valid shapefile package. Drafting
   * a data table still fail-closes when the author selects columns.
   *
   * @param array<array-key, mixed> $entries
   *   Relative names mapped to temporary local paths that are valid only
   *   during this call.
   * @param string $digest
   *   SHA-256 of the scanned archive.
   *
   * @return array<string, mixed>
   *   Review metadata safe to store in form state or the inspection queue.
   */
  public function inspect(array $entries, string $digest): array {
    $result = Package::inspect($entries, $digest);
    $dbf = $this->dbf($entries);
    if ($dbf === NULL) {
      return $result;
    }
    try {
      $result['attribute_fields'] = $this->dbfReader->describe($dbf['path'], $dbf['encoding']);
    }
    catch (MalformedDbfException | DbfLimitException) {
      // Keep the package review; the author can still save the ZIP draft.
    }
    return $result;
  }

  /**
   * Locates the staged DBF and optional CPG among scanned members.
   *
   * @param array<array-key, mixed> $entries
   *   Relative names mapped to local paths.
   *
   * @return array{path: string, encoding: string|null}|null
   *   Local DBF path and declared encoding, or NULL when the package has no
   *   attribute table.
   */
  public function dbf(array $entries): ?array {
    $path = NULL;
    $encoding = NULL;
    foreach ($entries as $name => $file) {
      if (!is_string($name) || !is_string($file)) {
        continue;
      }
      $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if ($extension === 'dbf') {
        $path = $file;
      }
      elseif ($extension === 'cpg' && is_file($file) && filesize($file) <= 80) {
        $declared = trim((string) file_get_contents($file));
        $encoding = $declared === '' ? NULL : $declared;
      }
    }
    return $path === NULL ? NULL : ['path' => $path, 'encoding' => $encoding];
  }

}
