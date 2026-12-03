<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Hook;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;

/**
 * Contains hooks regarding AI editorial feedback.
 */
final class FeedbackHooks {

  use AutowireTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_ai_editorial_session_delete().
   *
   * Feedback points at the session and at the conversation row it is about,
   * and both are gone once the session is deleted. Entity references do not
   * cascade, so we delete the feedback of the session here.
   */
  #[Hook('ai_editorial_session_delete')]
  public function deleteSessionFeedback(EntityInterface $entity): void {
    assert($entity instanceof AiEditorialSessionInterface);

    $storage = $this->entityTypeManager->getStorage('ai_editorial_feedback');
    $storage->delete($storage->loadByProperties(['session' => $entity->id()]));
  }

}
