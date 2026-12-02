<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;

/**
 * Access control handler for AI editorial feedback.
 *
 * An account that cannot view a session must not read the feedback given in
 * it, whatever other permissions it holds. So view access on the session
 * gates every operation here.
 */
class AiEditorialFeedbackAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    $admin_access = AccessResult::allowedIfHasPermission($account, 'administer ai editorial sessions');
    if ($admin_access->isAllowed()) {
      return $admin_access;
    }

    if (!$entity instanceof AiEditorialFeedbackInterface) {
      return AccessResult::neutral();
    }

    $session = $entity->getSession();
    if (!$session instanceof AiEditorialSessionInterface) {
      return AccessResult::forbidden()->addCacheableDependency($entity);
    }

    $session_access = $session->access('view', $account, TRUE);
    $owner = AccessResult::allowedIf((int) $entity->getOwnerId() === (int) $account->id())
      ->addCacheableDependency($entity)
      ->cachePerUser();

    return match ($operation) {
      'view' => $session_access->andIf(
        $owner->orIf(AccessResult::allowedIfHasPermission($account, 'audit ai editorial session')),
      ),
      'update', 'delete' => $session_access->andIf($owner),
      default => AccessResult::neutral()->addCacheableDependency($entity),
    };
  }

  /**
   * {@inheritdoc}
   *
   * There is no entity yet, so nothing points at the session the feedback
   * will belong to. The caller passes it as $context['session'].
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResult {
    $admin_access = AccessResult::allowedIfHasPermission($account, 'administer ai editorial sessions');
    if ($admin_access->isAllowed()) {
      return $admin_access;
    }

    $session = $context['session'] ?? NULL;
    if (!$session instanceof AiEditorialSessionInterface) {
      return AccessResult::neutral();
    }

    return $session->access('view', $account, TRUE);
  }

}
