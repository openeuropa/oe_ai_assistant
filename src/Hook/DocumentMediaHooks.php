<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\media\MediaInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Service\Drafting\DocumentExtractionProcessorInterface;

/**
 * Hooks for working-material document media entities.
 */
final class DocumentMediaHooks {

  use AutowireTrait;

  /**
   * Documents processed per cron run.
   */
  private const int CRON_BATCH = 5;

  /**
   * Seconds after which an in-flight document counts as abandoned.
   */
  private const int STALE_AFTER = 600;

  public function __construct(
    private readonly DocumentExtractionProcessorInterface $processor,
    private readonly Connection $database,
    private readonly SessionAccessQueryAlterInterface $sessionAccessQueryAlter,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_cron().
   *
   * Safety net for documents the app never triggered, lost requests and
   * crashed runs. Each picked document is driven to done or error.
   */
  #[Hook('cron')]
  public function processPendingDocuments(): void {
    $this->processor->processPending(self::CRON_BATCH, self::STALE_AFTER);
  }

  /**
   * Implements hook_media_presave().
   *
   * A new document, or one whose file was replaced, is handed back to the
   * processor for a fresh run; the processor owns the reset itself.
   */
  #[Hook('media_presave')]
  public function scheduleExtraction(MediaInterface $media): void {
    if (!$media->hasField(DocumentExtractionProcessorInterface::STATE_FIELD)) {
      return;
    }
    if (!$media->isNew() && !$this->sourceFileChanged($media)) {
      return;
    }

    $this->processor->schedule($media);
  }

  /**
   * Implements hook_ENTITY_TYPE_access() for media.
   */
  #[Hook('media_access')]
  public function mediaAccess(MediaInterface $media, $operation, AccountInterface $account): AccessResultInterface {
    if ($media->bundle() !== 'ai_context_document') {
      return AccessResult::neutral();
    }

    $referenced = $media->get('oe_ai_session')->referencedEntities();
    $session = reset($referenced);
    if (!$session instanceof AiEditorialSessionInterface) {
      // The session reference is required, so we only get here if a session
      // was deleted and its documents outlived it. Forbid those rather than
      // leave them readable by anyone with 'view media', but let a session
      // administrator through so the leftovers can still be cleaned up.
      return AccessResult::forbiddenIf(!$account->hasPermission('administer ai editorial sessions'), 'Document has no associated session.')
        ->cachePerPermissions()
        ->addCacheableDependency($media);
    }

    $session_operation = $operation === 'view' || $operation === 'view label' ? 'view' : 'update';

    $session_access = $session->access($session_operation, $account, TRUE);
    return AccessResult::forbiddenIf(!$session_access->isAllowed())
      ->inheritCacheability($session_access)
      ->addCacheableDependency($media);
  }

  /**
   * Implements hook_query_TAG_alter() for the 'media_access' tag.
   */
  #[Hook('query_media_access_alter')]
  public function queryMediaAccessAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    // Like mediaAccess(), let administrators see orphaned documents. Their
    // session is gone, so the subquery below would never match them.
    if ($this->currentUser->hasPermission('administer ai editorial sessions')) {
      return;
    }

    // Entity queries alias the media table 'base_table', but Views uses the
    // table name and may join media in through a relationship. So, like
    // core's node access alter, we filter every media table in the query.
    $tables = &$query->getTables();
    foreach ($tables as $alias => $table_info) {
      if (!is_string($table_info['table']) || !in_array($table_info['table'], ['media', 'media_field_data'], TRUE)) {
        continue;
      }

      $accessible = $query->orConditionGroup()
        ->condition("$alias.bundle", 'ai_context_document', '!=')
        ->condition("$alias.mid", $this->buildAccessibleDocumentQuery(), 'IN');

      if (empty($table_info['join type'])) {
        $query->condition($accessible);
        continue;
      }

      // For a joined media table, put the check in the join condition so an
      // inaccessible document comes back as NULL instead of dropping the row
      // it's joined to.
      $join_condition = $query->andConditionGroup()->condition($accessible);
      $join_condition->where($table_info['condition'], $table_info['arguments']);
      $tables[$alias]['arguments'] = [];
      $tables[$alias]['condition'] = $join_condition;
    }
  }

  /**
   * Builds a subquery of the context document IDs the current user may see.
   *
   * We use an IN subquery because a join would match one row per translation
   * and inflate counts and pager totals.
   */
  private function buildAccessibleDocumentQuery(): SelectInterface {
    $accessible_sessions = $this->database->select('ai_editorial_session', 'base_table')
      ->fields('base_table', ['id']);
    $this->sessionAccessQueryAlter->queryAiEditorialSessionAccessAlter($accessible_sessions);

    return $this->database->select('media__oe_ai_session', 'document_session')
      ->fields('document_session', ['entity_id'])
      ->condition('document_session.oe_ai_session_target_id', $accessible_sessions, 'IN');
  }

  /**
   * Implements hook_ENTITY_TYPE_create_access() for media.
   *
   * Context documents are only ever created by the drafting plugin, which
   * goes straight to the storage and never asks for create access. Forbidding
   * it here closes the generic routes such as /media/add, where there is no
   * session to tie the document to.
   */
  #[Hook('media_create_access')]
  public function mediaCreateAccess(AccountInterface $account, array $context, $entity_bundle): AccessResultInterface {
    if ($entity_bundle !== 'ai_context_document') {
      return AccessResult::neutral();
    }

    if ($account->hasPermission('administer ai editorial sessions')) {
      return AccessResult::neutral()->cachePerPermissions();
    }

    return AccessResult::forbidden('Context documents can only be created through the AI editorial assistant plugin.')
      ->cachePerPermissions();
  }

  /**
   * Checks whether the media source file target changed since the last save.
   */
  private function sourceFileChanged(MediaInterface $media): bool {
    $sourceField = $media->getSource()->getConfiguration()['source_field'] ?? '';
    $original = $media->getOriginal();
    if ($sourceField === '' || !$original instanceof MediaInterface || !$original->hasField($sourceField)) {
      return TRUE;
    }

    return (string) $original->get($sourceField)->target_id !== (string) $media->get($sourceField)->target_id;
  }

}
