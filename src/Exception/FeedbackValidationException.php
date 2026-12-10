<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Exception;

use Drupal\Core\Entity\EntityStorageException;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Thrown by AiEditorialSession::saveFeedback() on a value a field refuses.
 *
 * It extends EntityStorageException, so a caller that already handles a
 * failed save catches this one too.
 */
class FeedbackValidationException extends EntityStorageException {

  /**
   * Constructs a new FeedbackValidationException.
   *
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations the entity reported.
   */
  public function __construct(
    private readonly ConstraintViolationListInterface $violations,
  ) {
    $messages = [];
    foreach ($violations as $violation) {
      $messages[] = (string) $violation->getMessage();
    }
    parent::__construct('The feedback is invalid: ' . implode(' ', $messages));
  }

  /**
   * Returns the violations, one per value a field refused.
   */
  public function getViolations(): ConstraintViolationListInterface {
    return $this->violations;
  }

}
