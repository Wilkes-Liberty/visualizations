<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\file\Entity\File;
use Drupal\Tests\BrowserTestBase;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks permission, field-selection errors and unpublished accessible output.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AttributeTableDraftFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'file',
    'visualizations',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function prepareSettings(): void {
    parent::prepareSettings();
    $directory = DRUPAL_ROOT . '/' . $this->siteDirectory . '/private';
    mkdir($directory, 0775, TRUE);
    $settings['settings']['file_private_path'] = (object) [
      'value' => $directory,
      'required' => TRUE,
    ];
    $this->writeSettings($settings);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalPlaceBlock('local_tasks_block');
  }

  /**
   * Anonymous visitors and accounts without the draft permission receive 403.
   */
  public function testRoutePermission(): void {
    $file = $this->scannedDbf();
    $path = 'admin/content/visualizations/attribute-tables/draft/' . $file->id();
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Authors must select a field, caption and summary before a draft is stored.
   */
  public function testValidationErrors(): void {
    $author = $this->drupalCreateUser(['draft visualization attribute tables']);
    $this->drupalLogin($author);
    $file = $this->scannedDbf($author->id());
    $this->drupalGet('admin/content/visualizations/attribute-tables/draft/' . $file->id());
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Attribute fields to include');
    $assert->pageTextContains('Choose one or more fields from the scanned attribute table.');
    $assert->pageTextContains('Table caption');
    $assert->pageTextContains('A short visible title for the table.');
    $assert->pageTextContains('Table summary');
    $assert->pageTextContains('Describe how to read the table for people using a screen reader.');
    $assert->pageTextContains('The draft is saved unpublished');
    $this->submitForm([], 'Save unpublished draft');
    $assert->pageTextContains('Select at least one attribute field to include as a column.');
    $assert->pageTextContains('Enter a table caption.');
    $assert->pageTextContains('Enter a table summary for screen readers.');
    $this->assertCount(0, AttributeTable::loadMultiple());
  }

  /**
   * Selecting KIND stores only that column as an unpublished accessible table.
   */
  public function testDraftTableIsUnpublishedAndAccessible(): void {
    $author = $this->drupalCreateUser([
      'draft visualization attribute tables',
      'access content',
    ]);
    $this->drupalLogin($author);
    $file = $this->scannedDbf($author->id());
    $this->drupalGet('admin/content/visualizations/attribute-tables/draft/' . $file->id());
    $this->submitForm([
      'columns[KIND]' => TRUE,
      'caption' => 'Park kinds',
      'summary' => 'Each row is a park in the scanned layer.',
    ], 'Save unpublished draft');
    $tables = AttributeTable::loadMultiple();
    $this->assertCount(1, $tables);
    $table = reset($tables);
    $this->assertFalse($table->isPublished());
    $this->assertSame(['KIND'], array_column($table->getColumns(), 'name'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'table caption');
    $this->assertSession()->elementExists('css', 'th[scope="col"]');
    $this->assertSession()->elementAttributeContains('css', 'table', 'aria-describedby', 'visualization-attribute-table-summary-');
    $this->assertSession()->pageTextContains('Park kinds');
    $this->assertSession()->pageTextContains('Each row is a park in the scanned layer.');
    $this->assertSession()->pageTextContains('Park');
    $this->assertSession()->pageTextContains('Lake');
    $this->assertSession()->pageTextNotContains('Cedar Park');
    $this->drupalLogout();
    $this->drupalGet('admin/content/visualizations/attribute-tables/' . $table->id());
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Copies the parks fixture into private storage as the signed-in author.
   */
  private function scannedDbf(int|string|null $uid = NULL): File {
    $directory = $this->container->get('file_system')->realpath('private://');
    $this->assertIsString($directory);
    $destination = $directory . '/parks-' . bin2hex(random_bytes(4)) . '.dbf';
    $copied = copy(dirname(__DIR__, 2) . '/fixtures/parks.dbf', $destination);
    $this->assertTrue($copied);
    $file = File::create([
      'uri' => 'private://' . basename($destination),
      'filename' => 'parks.dbf',
      'uid' => $uid ?? 0,
    ]);
    $file->save();
    return $file;
  }

}
