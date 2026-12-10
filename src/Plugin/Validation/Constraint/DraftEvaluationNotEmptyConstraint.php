<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\Validation\Constraint;

use Drupal\Core\Entity\Plugin\Validation\Constraint\CompositeConstraintBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;

/**
 * Checks that a draft evaluation has a quality, an issue or a remark.
 */
#[Constraint(
  id: 'DraftEvaluationNotEmpty',
  label: new TranslatableMarkup('Draft evaluation not empty', [], ['context' => 'Validation']),
  type: 'entity:ai_editorial_feedback',
)]
final class DraftEvaluationNotEmptyConstraint extends CompositeConstraintBase {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'A draft evaluation needs a quality, an issue or a remark.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

  /**
   * {@inheritdoc}
   */
  public function coversFields(): array {
    return ['quality', 'issues', 'remark'];
  }

}
