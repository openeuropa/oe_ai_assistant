<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\Validation\Constraint;

use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Validates the DraftEvaluationNotEmpty constraint.
 */
final class DraftEvaluationNotEmptyConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$constraint instanceof DraftEvaluationNotEmptyConstraint) {
      throw new UnexpectedTypeException($constraint, DraftEvaluationNotEmptyConstraint::class);
    }

    // The rule applies to draft evaluations only. A rating has none of
    // these fields.
    if (!$value instanceof AiEditorialFeedbackInterface || $value->bundle() !== 'draft') {
      return;
    }

    foreach (['quality', 'issues'] as $field) {
      if ($value->hasField($field) && !$value->get($field)->isEmpty()) {
        return;
      }
    }

    // A remark of only spaces has no text.
    if ($value->hasField('remark') && trim((string) $value->get('remark')->value) !== '') {
      return;
    }

    $this->context->addViolation($constraint->message);
  }

}
