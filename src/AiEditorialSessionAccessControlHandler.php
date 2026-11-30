<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeTypeInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;

/**
 * Access control handler for AI editorial sessions.
 */
class AiEditorialSessionAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    if (!$entity instanceof AiEditorialSessionInterface) {
      return AccessResult::neutral();
    }

    $admin_access = AccessResult::allowedIfHasPermission($account, 'administer ai editorial sessions');
    if ($admin_access->isAllowed()) {
      return $admin_access;
    }

    return match ($operation) {
      'view', 'view label', 'update' => $this->checkSessionAccess($entity, $account),
      'delete' => AccessResult::neutral()->addCacheableDependency($entity)->cachePerPermissions(),
      default => AccessResult::neutral()->addCacheableDependency($entity),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResult {
    $admin_access = AccessResult::allowedIfHasPermission($account, 'administer ai editorial sessions');
    if ($admin_access->isAllowed()) {
      return $admin_access;
    }

    // Creating a session takes the same feature permission as using one
    // afterwards. Otherwise someone could create a session and then be
    // refused access to it, leaving it orphaned.
    $feature_access = AccessResult::allowedIfHasPermission($account, 'use oe ai assistant');
    if (!$feature_access->isAllowed()) {
      return $feature_access;
    }

    $content_type = $context['content_type'] ?? NULL;
    if (is_string($content_type) && $content_type !== '') {
      return $feature_access->andIf(AccessResult::allowedIfHasPermission($account, sprintf('create %s content', $content_type)));
    }

    $result = AccessResult::neutral()->cachePerPermissions();
    $node_types = \Drupal::entityTypeManager()
      ->getStorage('node_type')
      ->loadMultiple();

    foreach ($node_types as $node_type) {
      if (!$node_type instanceof NodeTypeInterface) {
        continue;
      }
      $result = $result->orIf(AccessResult::allowedIfHasPermission($account, sprintf('create %s content', $node_type->id())));
    }

    return $feature_access->andIf($result);
  }

  /**
   * Checks access to an existing session.
   */
  protected function checkSessionAccess(AiEditorialSessionInterface $entity, AccountInterface $account): AccessResult {
    $feature_access = AccessResult::allowedIfHasPermission($account, 'use oe ai assistant');
    if (!$feature_access->isAllowed()) {
      return AccessResult::forbidden()->inheritCacheability($feature_access)->addCacheableDependency($entity);
    }

    $access = AccessResult::neutral()->addCacheableDependency($entity);

    $node = $entity->getNode();
    if ($node !== NULL) {
      // We ask for node 'update' even when the session operation is 'view',
      // because the session holds pre-publication drafts that a plain node
      // viewer must not read. We fold in the boolean instead of orIf()'ing
      // the result itself: node access comes back forbidden for an account
      // without 'access content', and that would veto the tiers below.
      $node_access = $node->access('update', $account, TRUE);
      $access = $access
        ->orIf(AccessResult::allowedIf($node_access->isAllowed()))
        ->addCacheableDependency($node_access)
        ->addCacheableDependency($node);
    }

    // Before a node exists the target bundle is all we have to go on, so
    // anyone who can create that bundle counts as a collaborator. Once there
    // is a node, a bundle-wide create permission must not be enough to read
    // another editor's session.
    if ($node === NULL) {
      $content_type = $entity->getContentType();
      if ($content_type !== '') {
        $access = $access->orIf(AccessResult::allowedIfHasPermission($account, sprintf('create %s content', $content_type)));
      }
    }

    // The owner always keeps access, which is the only tier left for a
    // session with neither a node nor a content type to check against.
    $access = $access->orIf(
      AccessResult::allowedIf((int) $entity->getOwnerId() === (int) $account->id())->cachePerUser()
    );

    // Fall back to neutral rather than forbidden. A forbidden from here beats
    // an allowed coming out of hook_ai_editorial_session_access(), so another
    // module could never grant access to a session we turned down.
    return $access->isAllowed() ? $access : AccessResult::neutral()->inheritCacheability($access);
  }

}
