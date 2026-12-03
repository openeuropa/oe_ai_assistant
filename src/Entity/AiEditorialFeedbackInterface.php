<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Defines the interface for one feedback entry of an editorial session.
 *
 * Only the base fields get accessors here. What the user filled in is
 * configured per bundle, so read those values through the field API.
 */
interface AiEditorialFeedbackInterface extends ContentEntityInterface, EntityOwnerInterface, EntityChangedInterface {

  /**
   * Returns the session that holds the feedback.
   */
  public function getSession(): ?AiEditorialSessionInterface;

  /**
   * Returns the conversation row the feedback is about.
   */
  public function getMessage(): ?NeuronMessageInterface;

  /**
   * Returns the time the feedback was first given, as a Unix timestamp.
   */
  public function getCreatedTime(): int;

}
