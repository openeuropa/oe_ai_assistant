<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators\Assertions;

use NeuronAI\Evaluation\Assertions\AbstractAssertion;
use NeuronAI\Evaluation\AssertionResult;

/**
 * Passes when a boolean computed by the evaluator is true.
 */
final class IsTrue extends AbstractAssertion {

  /**
   * Builds the assertion.
   *
   * @param string $failureMessage
   *   What to report when the value is false.
   */
  public function __construct(
    private readonly string $failureMessage,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function evaluate(mixed $actual): AssertionResult {
    if (!is_bool($actual)) {
      throw new \InvalidArgumentException(static::class . ' evaluates a boolean, got ' . get_debug_type($actual));
    }

    return $actual ? AssertionResult::pass(1.0) : AssertionResult::fail(0.0, $this->failureMessage);
  }

}
