<?php

declare(strict_types=1);

namespace Drupal\visualizations\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AccountInterface;
use Drupal\filter\FilterFormatInterface;
use Drupal\layout_builder\SectionListInterface;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drupal\visualizations\Form\MediaPlacementFilter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reports visible, current node references to one reusable visualization.
 */
final class MediaPlacements extends ControllerBase {

  private const DIRECT_PAGE_SIZE = 25;
  private const TRACKED_LIMIT = 250;
  private const PARAGRAPH_LIMIT = 250;
  private const EMBED_TYPES = ['text', 'text_long', 'text_with_summary'];
  private const MAX_EMBED_BYTES = 128 * 1024;
  private const MEDIA_BLOCK = 'visualizations_media';

  /**
   * Constructs the report with optional Entity Usage integration.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    private readonly EntityFieldManagerInterface $fields,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly AccountInterface $account,
    private readonly ?object $usage,
    private readonly Connection $database,
  ) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('entity_field.manager'),
      $container->get('entity.repository'),
      $container->get('current_user'),
      $container->get('entity_usage.usage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
      $container->get('database'),
    );
  }

  /**
   * Builds the report for the selected Media item.
   */
  public function build(Request $request): array {
    $build = [
      '#cache' => ['max-age' => 0],
      'scope' => [
        '#plain_text' => $this->t('Find direct Media fields and reusable Media blocks on current page revisions. With Entity Usage and permission to view its statistics, also check indexed embeds and Paragraphs.'),
      ],
    ];
    $bundles = $this->mediaBundles();
    $id = $request->query->getString('media');
    $media = NULL;
    if ($id !== '') {
      if (!filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
        throw new NotFoundHttpException();
      }
      // The report can be rebuilt after a moderation or access change within
      // the same request. Drupal caches entity decisions by revision.
      foreach (['media', 'node'] as $type) {
        $this->entityTypeManager()->getAccessControlHandler($type)->resetCache();
      }
      $raw = $this->entityTypeManager()->getStorage('media')->load($id);
      if (!$raw instanceof MediaInterface || !in_array($raw->bundle(), $bundles, TRUE)) {
        throw new NotFoundHttpException();
      }
      $media = $this->entityRepository->getTranslationFromContext($raw);
      if (!$this->visibleMedia($media)) {
        throw new NotFoundHttpException();
      }
    }
    if (!$bundles) {
      $build['empty'] = ['#plain_text' => $this->t('Create a Media type with a Visualization field to start tracking reuse.')];
      return $build;
    }

    $form_state = new FormState();
    $form_state->addBuildInfo('args', [$bundles, $media]);
    $build['filter'] = $this->formBuilder()->buildForm(MediaPlacementFilter::class, $form_state);
    if ($media instanceof MediaInterface) {
      $build['direct'] = $this->table(
        (string) $this->t('Direct Media field placements'),
        $this->direct($media),
      );
      $build['pager'] = ['#type' => 'pager', '#element' => 0];
      $build['layouts'] = $this->table(
        (string) $this->t('Layout Builder Media placements'),
        $this->layouts($media),
      );
      $build['layout_pager'] = ['#type' => 'pager', '#element' => 1];
      if ($this->usage && $this->account->hasPermission('access entity usage statistics')
        && method_exists($this->usage, 'listSources')
        && ($method = new \ReflectionMethod($this->usage, 'listSources'))->isPublic()
        && $method->getNumberOfParameters() >= 3
      ) {
        $records = $this->usage->listSources($media, FALSE, self::TRACKED_LIMIT);
        $build['indexed'] = $this->table(
          (string) $this->t('Indexed Media embeds and Paragraphs'),
          $this->indexed($media, array_slice($records, 0, self::TRACKED_LIMIT)),
        );
        $build['indexed']['limit'] = [
          '#weight' => -1,
          '#plain_text' => $this->t('Checks up to @limit indexed relationships and @panels directly attached Paragraphs. Text values over 128 KiB are skipped. Results can be incomplete.', [
            '@limit' => self::TRACKED_LIMIT,
            '@panels' => self::PARAGRAPH_LIMIT,
          ]),
        ];
      }
    }
    return $build;
  }

  /**
   * Finds Media bundles using the shared visualization field.
   *
   * @return list<string>
   *   Media bundle IDs.
   */
  private function mediaBundles(): array {
    $bundles = [];
    foreach ($this->fields->getFieldMapByFieldType('visualization')['media'] ?? [] as $field) {
      foreach ($field['bundles'] as $bundle) {
        $bundles[$bundle] = $bundle;
      }
    }
    return array_values($bundles);
  }

  /**
   * Queries available direct Media reference fields without scanning pages.
   */
  private function direct(MediaInterface $media): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $query = $storage->getQuery()->accessCheck(TRUE);
    $references = $query->orConditionGroup();
    $names = [];
    foreach ($this->fields->getFieldStorageDefinitions('node') as $name => $definition) {
      if (!$definition->hasCustomStorage() && $definition->getType() === 'entity_reference' && $definition->getSetting('target_type') === 'media') {
        $references->condition($name . '.target_id', $media->id());
        $names[] = $name;
      }
    }
    if (!$names) {
      return [];
    }
    $ids = $query->condition($references)->sort('nid', 'DESC')->pager(self::DIRECT_PAGE_SIZE, 0)->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      foreach ($node->getTranslationLanguages() as $language) {
        $translation = $this->translation($node, $media, $language->getId());
        if (!$translation) {
          continue;
        }
        foreach ($names as $name) {
          $field = $this->visibleField($translation, $name);
          if (!$field) {
            continue;
          }
          foreach ($field->getValue() as $item) {
            if ((string) $item['target_id'] === (string) $media->id()) {
              $this->addRow($rows, $translation, $field);
              break;
            }
          }
        }
      }
    }
    return $rows;
  }

  /**
   * Verifies reusable Media blocks in current per-page layout overrides.
   */
  private function layouts(MediaInterface $media): array {
    $table = 'node__layout_builder__layout';
    if (!$this->database->schema()->tableExists($table)) {
      return [];
    }
    $nodes = $this->database->select('node_field_data', 'content');
    $nodes->addTag('node_access')->addMetaData('base_table', 'node_field_data');
    $nodes->innerJoin($table, 'layouts', 'layouts.entity_id = content.nid AND layouts.revision_id = content.vid');
    $nodes->condition('layouts.deleted', 0);

    // The SQL match only selects candidates. Check exact plugin configuration
    // and field access on each loaded translation before including a row.
    $contains = match ($this->database->driver()) {
      'pgsql' => "position(convert_to(%s, 'UTF8') in layouts.layout_builder__layout_section)",
      'sqlite' => 'instr(CAST(layouts.layout_builder__layout_section AS BLOB), CAST(%s AS BLOB))',
      default => 'LOCATE(%s, layouts.layout_builder__layout_section)',
    };
    $nodes->where(sprintf($contains, ':media_block') . ' > 0', [':media_block' => serialize(self::MEDIA_BLOCK)]);
    $nodes->where(sprintf($contains, ':media_uuid') . ' > 0', [':media_uuid' => serialize($media->uuid())]);
    $nodes->distinct()->fields('content', ['nid'])->orderBy('content.nid', 'DESC');
    /** @var \Drupal\Core\Database\Query\PagerSelectExtender $pager */
    $pager = $nodes->extend(PagerSelectExtender::class);
    $ids = $pager->element(1)->limit(self::DIRECT_PAGE_SIZE)->execute()->fetchCol();

    $rows = [];
    foreach ($this->entityTypeManager()->getStorage('node')->loadMultiple($ids) as $node) {
      foreach ($node->getTranslationLanguages() as $language) {
        $translation = $this->translation($node, $media, $language->getId());
        if (!$translation) {
          continue;
        }
        // Core deliberately denies viewing the raw layout field. Inspect its
        // section storage only to match the block ID and selected Media UUID.
        // The report outputs the visible host and a generic field label.
        $layout = $translation->hasField('layout_builder__layout') ? $translation->get('layout_builder__layout') : NULL;
        if (!$layout instanceof SectionListInterface) {
          continue;
        }
        foreach ($layout->getSections() as $section) {
          foreach ($section->getComponents() as $component) {
            if ($component->getPluginId() === self::MEDIA_BLOCK && ($component->toArray()['configuration']['media_uuid'] ?? NULL) === $media->uuid()) {
              $this->addRow($rows, $translation, $layout);
            }
          }
        }
      }
    }
    return $rows;
  }

  /**
   * Verifies indexed embeds and Paragraphs against current translated fields.
   *
   * @param \Drupal\media\MediaInterface $media
   *   Selected visualization Media.
   * @param array $records
   *   A bounded window of Entity Usage rows for the selected Media entity.
   *
   * @return array
   *   Visible page translations and their verified field labels.
   */
  private function indexed(MediaInterface $media, array $records): array {
    $pending = [];
    $children = [];
    foreach ($records as $record) {
      if ((int) $record['count'] <= 0 || !ctype_digit((string) $record['source_id'])) {
        continue;
      }
      if ($record['source_type'] === 'node'
        && in_array($record['method'], ['media_embed', 'entity_reference_revision_field'], TRUE)) {
        $pending[$record['source_id']][] = $record;
      }
      elseif ($record['source_type'] === 'paragraph' && in_array($record['method'], ['media_embed', 'entity_reference'], TRUE)) {
        $children[$record['source_id']][] = $record;
      }
    }

    // Entity Usage 5 records the host field. Earlier versions record the
    // Paragraph, whose parent metadata is only a hint until verified below.
    if ($this->entityTypeManager()->hasDefinition('paragraph')) {
      $this->entityTypeManager()->getAccessControlHandler('paragraph')->resetCache();
      foreach ($this->entityTypeManager()->getStorage('paragraph')->loadMultiple(array_keys($children)) as $child) {
        if (!$child instanceof ContentEntityInterface || $child->get('parent_type')->value !== 'node') {
          continue;
        }
        foreach ($children[$child->id()] as $record) {
          if ((string) $child->getRevisionId() === (string) $record['source_vid']) {
            $pending[$child->get('parent_id')->value][] = [
              'source_langcode' => $record['source_langcode'],
              'field_name' => (string) $child->get('parent_field_name')->value,
              'method' => 'entity_reference_revision_field',
              'child' => $record,
            ];
          }
        }
      }
    }

    $rows = [];
    $remaining = self::PARAGRAPH_LIMIT;
    foreach ($this->entityTypeManager()->getStorage('node')->loadMultiple(array_keys($pending)) as $node) {
      foreach ($pending[$node->id()] as $record) {
        if (!isset($record['child']) && (string) $node->getRevisionId() !== (string) $record['source_vid']) {
          continue;
        }
        $translation = $this->translation($node, $media, $record['source_langcode']);
        if (!$translation) {
          continue;
        }
        $field = $this->visibleField($translation, $record['field_name']);
        if (!$field) {
          continue;
        }
        $confirmed = $record['method'] === 'media_embed'
          ? $this->containsEmbed($field, $media)
          : $this->containsParagraphMedia($field, $media, $record['child'] ?? NULL, $remaining);
        if ($confirmed) {
          $this->addRow($rows, $translation, $field);
        }
      }
    }
    return $rows;
  }

  /**
   * Checks a single Paragraph level and the exact revision held by the host.
   */
  private function containsParagraphMedia(FieldItemListInterface $field, MediaInterface $media, ?array $candidate, int &$remaining): bool {
    $definition = $field->getFieldDefinition();
    if ($definition->getType() !== 'entity_reference_revisions' || $definition->getSetting('target_type') !== 'paragraph') {
      return FALSE;
    }
    $host = $field->getEntity();
    $langcode = $host->language()->getId();
    foreach ($field as $item) {
      if ($remaining <= 0) {
        return FALSE;
      }
      $remaining--;
      $id = (string) $item->get('target_id')->getValue();
      $vid = (string) $item->get('target_revision_id')->getValue();
      if ($candidate && ((string) $candidate['source_id'] !== $id || (string) $candidate['source_vid'] !== $vid)) {
        continue;
      }
      $child = $item->get('entity')->getValue();
      if (!$child instanceof ContentEntityInterface
        || (string) $child->id() !== $id
        || (string) $child->getRevisionId() !== $vid
        || $child->get('parent_type')->value !== 'node'
        || (string) $child->get('parent_id')->value !== (string) $host->id()
        || $child->get('parent_field_name')->value !== $field->getName()
        || !$child->hasTranslation($langcode)) {
        continue;
      }
      $translation = $child->getTranslation($langcode);
      if (!$translation->access('view', $this->account)) {
        continue;
      }
      foreach ($translation->getFieldDefinitions() as $name => $leaf) {
        if ($leaf->isComputed() || ($candidate && $candidate['field_name'] !== $name)) {
          continue;
        }
        $reference = $leaf->getType() === 'entity_reference' && $leaf->getSetting('target_type') === 'media';
        if (!$reference && !in_array($leaf->getType(), self::EMBED_TYPES, TRUE)) {
          continue;
        }
        if ($candidate && $candidate['method'] !== ($reference ? 'entity_reference' : 'media_embed')) {
          continue;
        }
        $values = $this->visibleField($translation, $name);
        if (!$values) {
          continue;
        }
        if (!$reference && $this->containsEmbed($values, $media)) {
          return TRUE;
        }
        if ($reference) {
          foreach ($values as $value) {
            if ((string) $value->get('target_id')->getValue() === (string) $media->id()) {
              return TRUE;
            }
          }
        }
      }
    }
    return FALSE;
  }

  /**
   * Requires visibility of the Media label and a visualization field.
   */
  private function visibleMedia(MediaInterface $media): bool {
    if (!$media->access('view', $this->account) || !$this->visibleField($media, 'name')) {
      return FALSE;
    }
    foreach ($media->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() === 'visualization' && $this->visibleField($media, $name)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Respects both the host translation and resolved Media translation access.
   */
  private function translation(NodeInterface $node, MediaInterface $media, string $langcode): ?NodeInterface {
    if (!$node->hasTranslation($langcode)) {
      return NULL;
    }
    $translation = $node->getTranslation($langcode);
    $resolved = $this->entityRepository->getTranslationFromContext($media, $langcode);
    return $translation->access('view', $this->account)
      && $this->visibleField($translation, 'title')
      && $this->visibleMedia($resolved)
      ? $translation : NULL;
  }

  /**
   * Returns a readable field for the current account.
   */
  private function visibleField(ContentEntityInterface $entity, string $name): ?FieldItemListInterface {
    if (!$entity->hasField($name)) {
      return NULL;
    }
    $field = $entity->get($name);
    return $field->access('view', $this->account) ? $field : NULL;
  }

  /**
   * Looks up a native Media tag without running any text filter.
   */
  private function containsEmbed(FieldItemListInterface $field, MediaInterface $media): bool {
    if (!in_array($field->getFieldDefinition()->getType(), self::EMBED_TYPES, TRUE)) {
      return FALSE;
    }
    $formats = $this->entityTypeManager()->getStorage('filter_format');
    foreach ($field->getValue() as $value) {
      $format = isset($value['format']) ? $formats->load($value['format']) : NULL;
      if (!$format instanceof FilterFormatInterface || !$format->status() || !$format->filters()->has('media_embed') || !($format->filters()->get('media_embed')->getConfiguration()['status'] ?? FALSE)) {
        continue;
      }
      // Inspect the stored markup as inert text. Never fetch a referenced URL.
      foreach (['value', 'summary'] as $property) {
        $text = $value[$property] ?? '';
        if (strlen($text) > self::MAX_EMBED_BYTES || !str_contains($text, $media->uuid())) {
          continue;
        }
        foreach (Html::load($text)->getElementsByTagName('drupal-media') as $tag) {
          if ($tag->getAttribute('data-entity-type') === 'media' && $tag->getAttribute('data-entity-uuid') === $media->uuid()) {
            return TRUE;
          }
        }
      }
    }
    return FALSE;
  }

  /**
   * Groups several confirmed fields by visible host and translation.
   */
  private function addRow(array &$rows, NodeInterface $node, FieldItemListInterface $field): void {
    $language = $node->language();
    $key = $node->id() . ':' . $language->getId();
    $rows[$key]['link'] ??= $node->toLink(options: ['language' => $language])->toRenderable();
    $rows[$key]['language'] ??= $language->getName();
    $rows[$key]['status'] ??= $node->isPublished() ? $this->t('Published') : $this->t('Unpublished');
    $rows[$key]['fields'][$field->getName()] = (string) $field->getFieldDefinition()->getLabel();
  }

  /**
   * Renders a keyboard-scrollable table without exposing raw index data.
   */
  private function table(string $label, array $rows): array {
    $table = [
      '#type' => 'table',
      '#caption' => $label,
      '#header' => [$this->t('Page'), $this->t('Language'), $this->t('Status'), $this->t('Fields')],
      '#empty' => $this->t('No visible placements were verified.'),
    ];
    foreach ($rows as $row) {
      $table['#rows'][] = [
        ['data' => $row['link']],
        ['data' => ['#plain_text' => $row['language']]],
        ['data' => ['#plain_text' => (string) $row['status']]],
        ['data' => ['#plain_text' => implode(', ', $row['fields'])]],
      ];
    }
    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['visualizations-table-scroll'],
        'role' => 'region',
        'tabindex' => 0,
        'aria-label' => $label,
      ],
      '#attached' => ['library' => ['visualizations/admin_table']],
      'table' => $table,
    ];
  }

}
