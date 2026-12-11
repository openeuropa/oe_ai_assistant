<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\node\NodeInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Defines the interface for AI editorial sessions.
 */
interface AiEditorialSessionInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  /**
   * Returns the target content type machine name.
   */
  public function getContentType(): string;

  /**
   * Returns the session status.
   */
  public function getStatus(): string;

  /**
   * Sets the session status.
   */
  public function setStatus(string $status): self;

  /**
   * Returns the node saved by this session, if any.
   */
  public function getNode(): ?NodeInterface;

  /**
   * Sets the node saved by this session.
   */
  public function setNode(int $nid): self;

  /**
   * Returns the stored conversations of this session, grouped by thread.
   *
   * @return array
   *   The stored messages, keyed by thread ID, each thread oldest row first.
   */
  public function conversationThreads(): array;

  /**
   * Returns the thread that holds the editor's own conversation.
   */
  public function editorialThread(): string;

  /**
   * Counts author chat messages, excluding tool results and internal prompts.
   *
   * Messages from every editor participating in the session are included.
   */
  public function authorMessageCount(): int;

  /**
   * Returns the stored rows of one thread of this session.
   *
   * A caller that only reads one thread does not have to load and group
   * every thread of the session to get it.
   *
   * @param string $threadId
   *   The thread ID, as ai_neuron composed it.
   *
   * @return \Drupal\ai_neuron\Entity\NeuronMessageInterface[]
   *   The thread's rows, oldest first; empty when the thread has none.
   */
  public function conversationThread(string $threadId): array;

  /**
   * Returns what the tools of this session answered, in the order they ran.
   *
   * @return array
   *   One entry per settled call, shaped {name, result}, the result decoded.
   */
  public function conversationToolResults(): array;

  /**
   * Removes every stored conversation of this session, sub-agent runs included.
   */
  public function deleteConversation(): void;

  /**
   * Records one entry in the activity of this session.
   *
   * The entry stores the time of the write. A write that fails only goes
   * to the log, so recording cannot break the change the caller just made.
   * A format the arguments cannot fill still throws, because that is a
   * mistake in the caller.
   *
   * @param \Drupal\oe_ai_assistant\Entity\ActivityType $type
   *   The kind of entry to record.
   * @param string $message
   *   The sentence to record, or a sprintf() format when the call passes
   *   arguments.
   * @param array $arguments
   *   The values for the format.
   * @param int|null $uid
   *   The user the entry records. NULL takes the account that asks, which
   *   a queue worker runs without.
   */
  public function recordActivity(ActivityType $type, string $message, array $arguments = [], ?int $uid = NULL): void;

  /**
   * Returns the most recent entries in the activity of this session.
   *
   * @param int|null $limit
   *   How many entries to read. NULL reads every one of them.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialSessionActivityInterface[]
   *   The entries, oldest first.
   */
  public function getLatestActivity(?int $limit = NULL): array;

  /**
   * Removes every entry in the activity of this session.
   */
  public function deleteActivity(): void;

  /**
   * Returns the feedback given in this session, oldest first.
   *
   * @param int|null $uid
   *   Only the feedback of this user. NULL reads every user's feedback,
   *   which the caller may only show to an account that audits sessions.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface[]
   *   The feedback entities.
   */
  public function feedback(?int $uid = NULL): array;

  /**
   * Returns one user's feedback of one kind on one conversation row.
   *
   * @param \Drupal\ai_neuron\Entity\NeuronMessageInterface $row
   *   The row of the conversation the feedback is on.
   * @param string $type
   *   The kind of feedback, 'message' or 'draft'.
   * @param string $target
   *   The id of the message for a rating, the id of the save call for an
   *   evaluation.
   * @param int|null $uid
   *   The user who gave it. NULL takes the account that asks.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface|null
   *   The feedback, or NULL when that user has given none.
   */
  public function ownFeedback(NeuronMessageInterface $row, string $type, string $target, ?int $uid = NULL): ?AiEditorialFeedbackInterface;

  /**
   * Stores the feedback of the account that asks on one row.
   *
   * A user has one feedback of each kind per target, so a second call
   * edits the entry they already have. When two calls arrive together,
   * one entry remains, with the values of the call that saved last.
   *
   * @param \Drupal\ai_neuron\Entity\NeuronMessageInterface $row
   *   The row of the conversation the feedback is on.
   * @param string $type
   *   The kind of feedback, 'message' or 'draft'.
   * @param string $target
   *   The id of the message for a rating, the id of the save call for an
   *   evaluation.
   * @param array $values
   *   The field values, by field name. A field the array leaves out is
   *   cleared, and a key that is not a field of the feedback is ignored.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface
   *   The stored feedback.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\FeedbackValidationException
   *   When a field refuses one of the values.
   */
  public function saveFeedback(NeuronMessageInterface $row, string $type, string $target, array $values): AiEditorialFeedbackInterface;

  /**
   * Removes every feedback given in this session.
   */
  public function deleteFeedback(): void;

}
