<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant_content_review;

/**
 * Marks a Neuron agent that a content review rule may run.
 *
 * The neuron_agent criterion sends such an agent one user message, holding the
 * rule's guidelines, the content and the answer format, and reads one JSON
 * object back. The agent needs no context.
 */
interface ContentReviewAgentInterface {

}
