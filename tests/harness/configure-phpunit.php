<?php

/**
 * @file
 * Points a copied core phpunit.xml at this lab's SQLite database.
 */

declare(strict_types=1);

$file = $argv[1] ?? '';
$lab = $argv[2] ?? '';
if ($file === '' || $lab === '' || !is_file($file)) {
  fwrite(STDERR, "Usage: php configure-phpunit.php <phpunit.xml> <lab>\n");
  exit(2);
}
$core_file = $lab . '/web/core/phpunit.xml';

$database = 'sqlite://localhost/' . $lab . '/web/sites/simpletest/test.sqlite';
$output = $lab . '/web/sites/simpletest/browser-output';
if (!is_dir($output) && !mkdir($output, 0775, TRUE) && !is_dir($output)) {
  throw new RuntimeException('Unable to create ' . $output);
}

$dist = $lab . '/web/core/phpunit.xml.dist';
$xml = is_file($dist) ? file_get_contents($dist) : file_get_contents($file);
$replacements = [
  'name="SIMPLETEST_BASE_URL" value=""' => 'name="SIMPLETEST_BASE_URL" value="http://127.0.0.1:8888"',
  "name='SIMPLETEST_BASE_URL' value=''" => 'name="SIMPLETEST_BASE_URL" value="http://127.0.0.1:8888"',
  'name="SIMPLETEST_DB" value=""' => 'name="SIMPLETEST_DB" value="' . $database . '"',
  "name='SIMPLETEST_DB' value=''" => 'name="SIMPLETEST_DB" value="' . $database . '"',
  'name="BROWSERTEST_OUTPUT_DIRECTORY" value=""' => 'name="BROWSERTEST_OUTPUT_DIRECTORY" value="' . $output . '"',
];
$updated = strtr($xml, $replacements);
if ($updated === $xml) {
  // Drupal 11 ships env values as empty strings with force="false".
  $updated = preg_replace(
    '/name="SIMPLETEST_BASE_URL" value="[^"]*"/',
    'name="SIMPLETEST_BASE_URL" value="http://127.0.0.1:8888"',
    $updated,
    1,
  );
  $updated = preg_replace(
    '/name="SIMPLETEST_DB" value="[^"]*"/',
    'name="SIMPLETEST_DB" value="' . $database . '"',
    $updated,
    1,
  );
  $updated = preg_replace(
    '/name="BROWSERTEST_OUTPUT_DIRECTORY" value="[^"]*"/',
    'name="BROWSERTEST_OUTPUT_DIRECTORY" value="' . $output . '"',
    $updated,
    1,
  );
}
$module = $lab . '/web/modules/contrib/visualizations';
$suite = "  <testsuites>\n    <testsuite name=\"visualizations\">\n";
foreach ([
  $module . '/tests/src',
  $module . '/modules/visualizations_providers/tests/src',
  $module . '/modules/visualizations_package/tests/src',
  $module . '/modules/visualizations_mcp/tests/src',
  $module . '/modules/visualizations_audit_chain/tests/src',
] as $directory) {
  $suite .= '      <directory suffix="Test.php">' . htmlspecialchars($directory, ENT_XML1) . "</directory>\n";
}
$suite .= "    </testsuite>\n  </testsuites>";
$updated = preg_replace('/<testsuites>.*<\/testsuites>/s', $suite, $updated, 1);

file_put_contents($file, $updated);
file_put_contents($core_file, $updated);
