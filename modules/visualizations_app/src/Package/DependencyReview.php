<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Package;

/**
 * Finds likely application resources without interpreting or fetching code.
 *
 * Literal links are hints for a reviewer. Dynamic paths, redirects and runtime
 * requests require separate testing and enforcement by the application host.
 *
 * @internal
 */
final class DependencyReview {

  /**
   * Nonempty HTML candidates, keyed by their original relative paths.
   */
  private array $pages = [];

  /**
   * Paths to candidate pages with an explicit document wrapper.
   */
  private array $documents = [];

  /**
   * Explicit local links, keyed first by source and then by destination.
   */
  private array $links = [];

  /**
   * Literal asset bases keyed by path, then by the declaring script.
   */
  private array $bases = [];

  /**
   * Distinct review messages.
   */
  private array $warnings = [];

  /**
   * External origins only. Do not retain URLs, query strings or credentials.
   */
  private array $external = [];

  /**
   * Caps the work spent on advisory text matching.
   */
  private int $remaining = 8192;

  /**
   * Creates the reviewer from the checked ZIP directory.
   */
  public function __construct(private readonly array $members) {
    foreach ($members as $name => $info) {
      if (!$info['size']) {
        $this->warn("Empty file: $name");
      }
      elseif (AppArchive::contentType($name) === 'text/html') {
        $this->pages[$name] = TRUE;
      }
    }
    if (!$this->pages) {
      throw new \InvalidArgumentException('Include at least one nonempty HTML page in the ZIP.');
    }
  }

  /**
   * Checks bounded, overlapping windows for common literal references.
   */
  public function read(string $name, string $path): void {
    $type = AppArchive::contentType($name);
    if (!in_array($type, ['text/html', 'text/css', 'text/javascript', 'model/gltf+json', 'image/svg+xml'], TRUE)) {
      return;
    }
    $input = fopen($path, 'rb');
    if (!$input) {
      throw new \InvalidArgumentException('A text file could not be read.');
    }
    try {
      $tail = '';
      while (!feof($input)) {
        $chunk = fread($input, 65536);
        if ($chunk === FALSE || ($chunk === '' && !feof($input))) {
          throw new \InvalidArgumentException('A text file could not be read completely.');
        }
        $text = $tail . $chunk;
        // Namespace identifiers in SVG and bundled libraries are not requests.
        $text = str_replace([
          'http://www.w3.org/2000/svg',
          'http://www.w3.org/1999/xlink',
          'http://www.w3.org/1999/xhtml',
          'http://www.w3.org/XML/1998/namespace',
        ], '', $text);
        if ($type === 'text/html' && preg_match('/<(?:!doctype\s+html|html|head|body)\b/i', $text)) {
          $this->documents[$name] = TRUE;
        }
        if ($this->remaining > 0) {
          $this->references($name, $text, $type);
        }
        $tail = substr($text, -1024);
      }
    }
    finally {
      fclose($input);
    }
  }

  /**
   * Reviews complete literal URLs, asset attributes, imports and CSS URLs.
   */
  private function references(string $name, string $text, string $type): void {
    $patterns = [
      '~(?<![\w:/])(https?://[a-z0-9._@:\[\]-]{1,300})(?=[/?\#"\'\s)]|$)~i',
    ];
    if (in_array($type, ['text/html', 'image/svg+xml'], TRUE)) {
      $patterns[] = '~\b(?:src|href|poster)\s*=\s*["\']([^"\'<>]{1,768})["\']~i';
      $patterns[] = '~\b(?:src|href|poster)\s*=\s*([^\s"\'<>]{1,768})(?=[\s>])~i';
    }
    if (in_array($type, ['text/html', 'text/css'], TRUE)) {
      $patterns[] = '~(?:\burl\s*\(\s*|@import\s+)["\']?([^"\'()\r\n]{1,768})["\')]+~i';
    }
    if (in_array($type, ['text/html', 'text/javascript'], TRUE)) {
      $patterns[] = '~\b(?:from\s+|import\s*|(?:import|fetch|new\s+URL)\s*\(\s*)["\']([^"\'\r\n]{1,768})["\']~';
    }
    if ($type === 'text/javascript') {
      // Only consider complete declarations of explicitly named asset paths.
      // Never evaluate expressions, template substitutions or computed paths.
      $patterns['base'] = '~(?:^|;)[ \t]{0,64}(?:export[ \t]+)?(?:const|let|var)[ \t]+'
        . '(?:base_?(?:path|url|dir)|(?:assets?|static|public|resources?)_?(?:base(?:_?(?:path|url))?|path|root|dir))'
        . '[ \t]*=[ \t]*(["\'`])(/[^"\'`\r\n]{1,510}/)\1[ \t]*;~im';
    }
    if ($type === 'model/gltf+json') {
      $patterns[] = '~"uri"\s*:\s*"([^"]{1,768})"~';
    }
    foreach ($patterns as $kind => $pattern) {
      $offset = 0;
      while (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE, $offset)) {
        $offset = $match[0][1] + strlen($match[0][0]);
        if ($kind === 'base') {
          // Allow adjacent declarations to share their separating semicolon.
          $offset--;
          $base = $match[2][0];
          if (preg_match('~^/(?:[a-z0-9_-][a-z0-9_.-]*/)+$~iD', $base)) {
            $this->bases[$base][$name] = TRUE;
          }
        }
        else {
          $this->reference($name, trim($match[1][0]));
        }
        if (--$this->remaining <= 0) {
          $this->warn('The dependency review reached its limit. Check additional references manually.');
          return;
        }
      }
    }
  }

  /**
   * Records origins or resolves a literal path against its containing file.
   */
  private function reference(string $name, string $source): void {
    if (str_starts_with($source, '//')) {
      $source = 'https:' . $source;
    }
    if (preg_match('~^https?://~i', $source)) {
      $parts = parse_url($source);
      $host = strtolower($parts['host'] ?? '');
      if (!$host || !preg_match('/^[a-z0-9.\[\]:-]+$/D', $host)) {
        return;
      }
      $origin = strtolower($parts['scheme']) . '://' . $host;
      if (isset($parts['port'])) {
        $origin .= ':' . $parts['port'];
      }
      if (count($this->external) < 128) {
        $this->external[$origin] = TRUE;
      }
      else {
        $this->warn('Only the first 128 external origins are shown.');
      }
      return;
    }
    $path = rawurldecode(substr($source, 0, strcspn($source, '?#')));
    if ($path === '' || str_contains($path, ':') || str_contains($path, '$') || str_contains($path, '\\')) {
      return;
    }
    $parts = str_starts_with($path, '/') ? [] : explode('/', $name);
    array_pop($parts);
    foreach (explode('/', $path) as $part) {
      if ($part === '' || $part === '.') {
        continue;
      }
      if ($part === '..') {
        if (array_pop($parts) === NULL) {
          $this->warn("A reference in $name points outside the package.");
          return;
        }
        continue;
      }
      if (!preg_match('/^[\p{L}\p{N}_ .()+@,-]+$/uD', $part)) {
        return;
      }
      $parts[] = $part;
    }
    $target = implode('/', $parts);
    if (str_ends_with($path, '/')) {
      $target = ltrim($target . '/index.html', '/');
    }
    if (isset($this->members[$target])) {
      if (isset($this->pages[$name])) {
        $this->links[$name][$target] = TRUE;
      }
    }
    else {
      $this->warn("Missing file: $target (referenced by $name)");
    }
  }

  /**
   * Limits feedback even for a large number of missing resources.
   */
  private function warn(string $message): void {
    if (count($this->warnings) < 100) {
      $this->warnings[$message] = TRUE;
    }
    else {
      $this->warnings['Additional warnings were omitted. Review the package before publishing.'] = TRUE;
    }
  }

  /**
   * Suggests an unambiguous folder for assets from a likely startup script.
   */
  private function suggestMount(string $start, string $script): string {
    if ($start === '' || !$this->remaining || count($this->bases) !== 1) {
      return '';
    }
    $base = array_key_first($this->bases);
    $sources = $this->bases[$base];
    if (!isset($sources[$script]) && !array_intersect_key($sources, $this->links[$start] ?? [])) {
      return '';
    }
    // A mount would shadow a matching folder already present in the ZIP.
    foreach ($this->members as $name => $info) {
      if (str_starts_with('/' . $name, $base)) {
        return '';
      }
    }
    return $base;
  }

  /**
   * Recommends a page and a separate matching script without changing either.
   *
   * @return array{pages: list<string>, start: string, script: string, mount: string, warnings: list<string>, external: list<string>}
   *   Suggested launch settings and review findings.
   */
  public function result(): array {
    $pages = array_keys($this->pages);
    $choices = count($pages) === 1 ? $pages : array_values(array_filter($pages, static function (string $path): bool {
      return in_array(strtolower(basename($path)), ['index.html', 'index.htm'], TRUE);
    }));
    $start = count($choices) === 1 ? $choices[0] : '';
    $script = '';
    if ($start === '') {
      $this->warn('Select a start page. The package contains several HTML pages.');
    }
    elseif (!isset($this->documents[$start])) {
      $sibling = substr($start, 0, -strlen(pathinfo($start, PATHINFO_EXTENSION))) . 'js';
      if (!empty($this->members[$sibling]['size']) && !isset($this->links[$start][$sibling])) {
        $script = $sibling;
        $this->warn("The HTML fragment does not link to $sibling. Confirm whether to load it.");
      }
    }
    $external = array_keys($this->external);
    sort($external, SORT_STRING);
    return [
      'pages' => $pages,
      'start' => $start,
      'script' => $script,
      'mount' => $this->suggestMount($start, $script),
      'warnings' => array_keys($this->warnings),
      'external' => $external,
    ];
  }

}
