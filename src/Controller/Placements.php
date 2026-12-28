<?php

namespace Drupal\visualizations\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Url;
use Drupal\layout_builder\SectionComponent;
use Drupal\layout_builder\SectionListInterface;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drupal\visualizations\Catalog;
use Drupal\visualizations\Form\Filters;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reports registered blocks in current node layout overrides.
 */
class Placements extends ControllerBase {

  /**
   * Constructs the report.
   */
  final public function __construct(
    protected readonly Connection $database,
    private readonly Catalog $catalog,
    private readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
      $container->get('visualizations.catalog'),
      $container->get('entity.repository'),
    );
  }

  /**
   * Limits candidate retrieval before loading and verifying actual sections.
   */
  public function build(Request $request): array {
    $this->entityTypeManager()->getAccessControlHandler('node')->resetCache();
    $types = [];
    foreach ($this->catalog->providers() as $id => $provider) {
      $types[$provider['block']] = (string) $provider['label'];
    }
    natcasesort($types);
    $languages = [];
    foreach ($this->languageManager()->getLanguages() as $id => $language) {
      $languages[$id] = $language->getName();
    }
    $build['#cache']['max-age'] = 0;
    $build['scope'] = ['#plain_text' => $this->t('Find visualization blocks in custom layouts on individual pages. Shared layout defaults, historical revisions and media references are excluded. Choose Withdrawn to list pages still using an item that is no longer approved, including ArcGIS catalog items when that module is enabled. The report does not change any content.')];
    $build['filters'] = $this->formBuilder()->getForm(new Filters($types, count($languages) > 1 ? $languages : []));
    $table = 'node__layout_builder__layout';
    if (!$types || !$this->database->schema()->tableExists($table)) {
      $build['empty'] = ['#markup' => $this->t('<p>No visualization layouts yet. Check the Library for available providers.</p>')];
      return $build;
    }
    $type = $request->query->get('type', '');
    if (isset($types[$type])) {
      $types = [$type => $types[$type]];
    }
    $nodes = $this->database->select('node_field_data', 'content');
    $nodes->addTag('node_access')->addMetaData('base_table', 'node_field_data');
    $nodes->innerJoin($table, 'layouts', 'layouts.entity_id = content.nid AND layouts.revision_id = content.vid');
    $nodes->condition('layouts.deleted', 0);
    $langcode = (string) $request->query->get('langcode', '');
    if ($langcode !== '' && isset($languages[$langcode])) {
      $nodes->condition('content.langcode', $langcode);
    }
    else {
      $nodes->condition('content.default_langcode', 1);
    }
    $title = trim($request->query->get('title', ''));
    if ($title !== '') {
      $nodes->condition('content.title', '%' . $this->database->escapeLike($title) . '%', 'LIKE');
    }

    // Section blobs contain binary data. Use byte searches to avoid truncation
    // at embedded NULs and literal matches to avoid LIKE wildcard expansion.
    $condition = $nodes->orConditionGroup();
    $expression = match ($this->database->driver()) {
      'pgsql' => "position(convert_to(%s, 'UTF8') in layouts.layout_builder__layout_section)",
      'sqlite' => 'instr(CAST(layouts.layout_builder__layout_section AS BLOB), CAST(%s AS BLOB))',
      default => 'LOCATE(%s, layouts.layout_builder__layout_section)',
    };
    foreach (array_keys($types) as $index => $id) {
      $placeholder = ':block' . $index;
      $condition->where(sprintf($expression, $placeholder) . ' > 0', [$placeholder => serialize($id)]);
    }
    $nodes->condition($condition)->distinct()->fields('content', ['nid'])->orderBy('content.nid', 'DESC');
    /** @var \Drupal\Core\Database\Query\PagerSelectExtender $pager */
    $pager = $nodes->extend(PagerSelectExtender::class);
    $pager->limit(25);
    $withdrawn = $request->query->get('withdrawn') === '1';
    return $build + $this->rows($pager->execute()->fetchCol(), $types, $langcode !== '' && isset($languages[$langcode]) ? $langcode : NULL, $withdrawn);
  }

  /**
   * Checks page access and exposes only registered component labels.
   */
  protected function rows(array $ids, array $types = [], ?string $langcode = NULL, bool $withdrawn = FALSE): array {
    $header = ['title' => $this->t('Page')];
    if ($types) {
      $header['type'] = $this->t('Visualization type');
    }
    $header['status'] = $this->t('Status');
    $header['actions'] = $this->t('Operations');
    $table = [
      '#type' => 'table',
      '#header' => $header,
      '#empty' => $withdrawn
        ? $this->t('No visible pages currently use a withdrawn visualization. Shared layout defaults, historical revisions, Media references outside Layout Builder and pages you cannot view are omitted.')
        : $this->t('No visible pages match these filters. Try another title, visualization type, language or catalog status.'),
    ];
    foreach ($this->entityTypeManager()->getStorage('node')->loadMultiple($ids) as $node) {
      if ($langcode !== NULL && !$node->hasTranslation($langcode)) {
        continue;
      }
      $display = $langcode !== NULL ? $node->getTranslation($langcode) : $node;
      if (!$display->access('view') || !$display->get('title')->access('view')) {
        continue;
      }
      $row = ['title' => $display->toLink(options: ['language' => $display->language()])->toRenderable()];
      if ($types) {
        // Core denies direct access to the raw layout field. Report only
        // registered provider labels on pages whose titles are visible.
        $layout = $display->hasField('layout_builder__layout') ? $display->get('layout_builder__layout') : NULL;
        if (!$layout instanceof SectionListInterface) {
          continue;
        }
        $labels = [];
        $has_withdrawn = FALSE;
        foreach ($layout->getSections() as $section) {
          foreach ($section->getComponents() as $component) {
            $plugin = $component->getPluginId();
            if (isset($types[$plugin])) {
              $labels[$plugin] = $types[$plugin];
              $has_withdrawn = $has_withdrawn || $this->componentWithdrawn($component, $display);
            }
          }
        }
        if (!$labels || ($withdrawn && !$has_withdrawn)) {
          continue;
        }
        $row['type'] = ['#plain_text' => implode(', ', $labels)];
      }
      $row['status'] = ['#plain_text' => $display->isPublished() ? $this->t('Published') : $this->t('Unpublished')];
      $links = array_filter($this->operations($display), static fn(array $link) => $link['url']->access());
      $row['actions'] = ['#type' => 'operations', '#links' => $links];
      $table[$node->id()] = $row;
    }
    return [
      '#cache' => ['max-age' => 0],
      'pages' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['visualizations-table-scroll'],
          'role' => 'region',
          'aria-label' => $this->t('Pages with visualizations'),
          'tabindex' => 0,
        ],
        '#attached' => ['library' => ['visualizations/admin_table']],
        'table' => $table,
      ],
      'pager' => ['#type' => 'pager'],
    ];
  }

  /**
   * Confirms a layout component still points at a withdrawn catalog item.
   */
  private function componentWithdrawn(SectionComponent $component, NodeInterface $host): bool {
    $plugin = $component->getPluginId();
    $configuration = $component->toArray()['configuration'] ?? [];
    if ($plugin === 'visualizations_media') {
      return $this->mediaComponentWithdrawn($configuration, $host);
    }
    $reference = $this->catalog->fromComponent($plugin, $configuration);
    return is_string($reference) && !$this->catalog->approved($reference);
  }

  /**
   * Resolves a Media block against the host translation and catalog.
   */
  private function mediaComponentWithdrawn(array $configuration, NodeInterface $host): bool {
    $uuid = $configuration['media_uuid'] ?? NULL;
    if (!is_string($uuid) || $uuid === '') {
      return FALSE;
    }
    $media = $this->entityRepository->loadEntityByUuid('media', $uuid);
    if (!$media instanceof MediaInterface) {
      return FALSE;
    }
    $translation = $this->entityRepository->getTranslationFromContext($media, $host->language()->getId());
    if (!$translation->access('view') || $translation->getSource()->getPluginId() !== 'visualization') {
      return FALSE;
    }
    $name = $translation->getSource()->getConfiguration()['source_field'] ?? '';
    if (!$translation->hasField($name) || !$translation->get($name)->access('view')) {
      return FALSE;
    }
    $value = (string) ($translation->get($name)->getValue()[0]['value'] ?? '');
    return $value !== '' && !$this->catalog->approved($value);
  }

  /**
   * Provides actions for each page before checking route access.
   */
  protected function operations(NodeInterface $node): array {
    $links['edit'] = ['title' => $this->t('Edit'), 'url' => $node->toUrl('edit-form')];
    if ($node->hasField('layout_builder__layout')) {
      $links['layout'] = [
        'title' => $this->t('Layout'),
        'url' => Url::fromRoute('layout_builder.overrides.node.view', ['node' => $node->id()]),
      ];
    }
    return $links;
  }

}
