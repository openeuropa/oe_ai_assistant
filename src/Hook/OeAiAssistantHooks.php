<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeTypeInterface;

/**
 * Hook implementations for the OpenEuropa AI Editorial Assistant module.
 */
final class OeAiAssistantHooks implements SessionAccessQueryAlterInterface {

  public function __construct(
    private readonly AccountProxyInterface $currentUser,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_query_ai_editorial_session_access_alter().
   *
   * This has to grant the same three tiers as
   * AiEditorialSessionAccessControlHandler::checkSessionAccess(): the owner,
   * anyone holding the content_type create permission, and anyone with node
   * update access.
   *
   * The node tier can't just add the 'node_access' tag to $query:
   * Select::preExecute() has already collected the alter hooks to run by the
   * time it calls us, so the tag would be a no-op.
   */
  #[Hook('query_ai_editorial_session_access_alter')]
  public function queryAiEditorialSessionAccessAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    if ($this->currentUser->hasPermission('administer ai editorial sessions')) {
      return;
    }

    if (!$this->currentUser->hasPermission('use oe ai assistant')) {
      $query->alwaysFalse();
      return;
    }

    $access = $query->orConditionGroup()
      ->condition('base_table.uid', (int) $this->currentUser->id());

    $creatable_types = [];
    foreach ($this->entityTypeManager->getStorage('node_type')->loadMultiple() as $node_type) {
      if ($node_type instanceof NodeTypeInterface && $this->currentUser->hasPermission(sprintf('create %s content', $node_type->id()))) {
        $creatable_types[] = $node_type->id();
      }
    }
    $updatable_nids = $this->buildUpdatableNodeQuery();

    if ($creatable_types !== [] || $updatable_nids !== NULL) {
      $query->leftJoin('ai_editorial_session__node', 'session_node', '%alias.entity_id = base_table.id');
    }

    if ($creatable_types !== []) {
      // As in checkSessionAccess(), the create permission only counts while
      // the session has no node. We test the joined node_field_data row
      // rather than session_node.node_target_id so that a reference to a
      // deleted node reads as no node at all: the join finds nothing for a
      // nid that is gone, which is what getNode() returns too.
      $query->leftJoin('ai_editorial_session__content_type', 'session_content_type', '%alias.entity_id = base_table.id');
      $query->leftJoin('node_field_data', 'content_type_node_data', '%alias.nid = session_node.node_target_id AND %alias.default_langcode = 1');
      $access->condition($query->andConditionGroup()
        ->condition('session_content_type.content_type_target_id', $creatable_types, 'IN')
        ->isNull('content_type_node_data.nid'));
    }

    if ($updatable_nids !== NULL) {
      $access->condition('session_node.node_target_id', $updatable_nids, 'IN');
    }

    $query->condition($access);
  }

  /**
   * Builds a subquery of the node IDs the current user may update.
   *
   * It's a subquery so we never bind one placeholder per session node. Only
   * the default translation counts, as in $node->access('update').
   * hook_node_access() vetoes such as content_moderation's are not visible
   * here; the entity access handler still decides on each session.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface|null
   *   The subquery, or NULL when no tier can grant the user anything.
   */
  private function buildUpdatableNodeQuery(): ?SelectInterface {
    if (!$this->currentUser->hasPermission('access content') && !$this->currentUser->hasPermission('bypass node access')) {
      return NULL;
    }

    $query = $this->database->select('node_field_data', 'n')
      ->fields('n', ['nid'])
      ->condition('n.default_langcode', 1);

    if ($this->currentUser->hasPermission('bypass node access')) {
      return $query;
    }

    $uid = (int) $this->currentUser->id();
    $updatable = $query->orConditionGroup();
    $has_tier = FALSE;
    foreach ($this->entityTypeManager->getStorage('node_type')->loadMultiple() as $node_type) {
      if (!$node_type instanceof NodeTypeInterface) {
        continue;
      }
      $type_id = $node_type->id();
      if ($this->currentUser->hasPermission('edit any ' . $type_id . ' content')) {
        $updatable->condition('n.type', $type_id);
        $has_tier = TRUE;
      }
      elseif ($this->currentUser->hasPermission('edit own ' . $type_id . ' content')) {
        $updatable->condition($query->andConditionGroup()
          ->condition('n.type', $type_id)
          ->condition('n.uid', $uid));
        $has_tier = TRUE;
      }
    }

    // With no hook_node_grants() implementation, core's alter bails out and
    // this subquery would match every node. We call preExecute() by hand
    // because a subquery used as a condition value is never executed itself.
    if ($this->moduleHandler->hasImplementations('node_grants')) {
      $grants = $this->database->select('node_field_data', 'g')
        ->fields('g', ['nid']);
      $grants->addTag('node_access');
      $grants->addMetaData('op', 'update');
      $grants->addMetaData('account', $this->currentUser);
      $grants->preExecute();
      $updatable->condition('n.nid', $grants, 'IN');
      $has_tier = TRUE;
    }

    return $has_tier ? $query->condition($updatable) : NULL;
  }

  /**
   * Implements hook_options_list_alter().
   *
   * Check create permissions to create the node types selector.
   *
   * @param array<int,mixed> $options
   *   Node types options.
   * @param array<int,mixed> $context
   *   Context of the call.
   */
  #[Hook('options_list_alter')]
  public function nodeTypesOptionsAccess(array &$options, array $context): void {
    if (!isset($context['entity']) || $context['entity']->getEntityType()->id() !== 'ai_editorial_session') {
      return;
    }
    $settings = $context['fieldDefinition']?->getSettings();
    if (isset($settings['target_type']) && $settings['target_type'] == 'node_type') {
      $accessHandler = \Drupal::entityTypeManager()->getAccessControlHandler('node');
      $valid_options = [];
      foreach ($options as $type => $option) {
        if ($accessHandler->createAccess($type)) {
          $valid_options[$type] = $option;
        }
      }
      $options = $valid_options;
    }
  }

}
