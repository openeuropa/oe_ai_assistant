<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Defines the interface for the draft stored by one drafting or amending run.
 */
interface AiEditorialDraftInterface extends ContentEntityInterface {

  /**
   * Returns the session the draft belongs to.
   */
  public function getSession(): ?AiEditorialSessionInterface;

  /**
   * Returns the version of the draft, as "major.minor".
   */
  public function getVersion(): string;

  /**
   * Returns the time the draft was stored, as a Unix timestamp.
   */
  public function getCreatedTime(): int;

  /**
   * Returns how the run ended: "drafted" or "failed".
   */
  public function getStatus(): string;

  /**
   * Returns what the editor had set up when the run started.
   *
   * @return array
   *   The tone, the template and the documents.
   */
  public function getContext(): array;

  /**
   * Returns the field groups the run drafted, with the status each reached.
   */
  public function getGroups(): array;

  /**
   * Returns the drafted field values, keyed by field name.
   */
  public function getDraftedFields(): array;

  /**
   * Returns the whole record the run stored, decoded from the 'record' field.
   *
   * @return array
   *   {version, run, status, context, groups, schemaGroups, fields, error}.
   *   An amended draft also has "amends", the version it was made from.
   */
  public function getRecord(): array;

}
