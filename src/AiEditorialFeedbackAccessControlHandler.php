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
 */
class AiEditorialFeedbackAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    if (!$entity instanceof AiEditorialFeedbackInterface) {
      return AccessResult::neutral();
    }

    // An entry whose session is gone is forbidden to everyone.
    // There is no session to check view access on, which is why the
    // administrator check comes after this guard.
    $session = $entity->getSession();
    if (!$session instanceof AiEditorialSessionInterface) {
      return AccessResult::forbidden()->addCacheableDependency($entity);
    }

    $admin_access = AccessResult::allowedIfHasPermission($account, 'administer ai editorial sessions');
    if ($admin_access->isAllowed()) {
      return $admin_access->addCacheableDependency($entity);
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

}
