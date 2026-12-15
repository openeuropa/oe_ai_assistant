<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity\Bundle;

use Drupal\oe_ai_assistant\Entity\AiEditorialDraftInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;

/**
 * Defines the interface for a session that drafts content.
 */
interface ContentCreationSessionInterface extends AiEditorialSessionInterface {

  /**
   * The entity type a session drafts for.
   */
  public const string ENTITY_TYPE_ID = 'node';

  /**
   * Returns the tone the editor selected.
   *
   * @return array|null
   *   The tone id, label and prompt, or NULL when the editor selected none.
   *
   * @throws \InvalidArgumentException
   *   When the stored tone is not one the bundle can draft with.
   */
  public function getTone(): ?array;

  /**
   * Returns the drafting template the editor selected.
   *
   * @return array|null
   *   The template id and label, or NULL without a template.
   *
   * @throws \InvalidArgumentException
   *   When the stored template is not one the bundle can draft with.
   */
  public function getTemplate(): ?array;

  /**
   * Returns the documents the editor attached as background.
   *
   * @return array
   *   The descriptors, each {id, title, category, status, filename, summary,
   *   meta, extract}. The extract is the full text when the pipeline produced
   *   one, NULL otherwise.
   */
  public function getDocuments(): array;

  /**
   * Returns one document the editor attached as background.
   *
   * @param string $id
   *   The document ID, as getDocuments() reports it.
   *
   * @return array|null
   *   The descriptor {id, title, category, status, filename, summary, meta,
   *   extract}, or NULL when no attached document carries that ID.
   */
  public function getDocument(string $id): ?array;

  /**
   * Returns the schema groups a new draft must match.
   *
   * @return array
   *   The groups, each with groupId, label, fieldNames and schemaSlice, in
   *   drafting order.
   */
  public function getFieldGroups(): array;

  /**
   * Returns a copy using the tone, template and documents a draft recorded.
   *
   * Documents no longer attached are left out.
   *
   * @param array $context
   *   The context the draft recorded: tone, template and documents.
   *
   * @return static
   *   The copy.
   */
  public function withDraftContext(array $context): static;

  /**
   * Stores the record of one drafting or amending run.
   *
   * @param array $record
   *   The record of the run: {version, run, status, context, groups,
   *   schemaGroups, fields, error}, plus "amends" on an amended draft. The
   *   version is stored normalized.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialDraftInterface
   *   The stored draft.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   *   When the session already holds a draft under that version.
   */
  public function recordDraft(array $record): AiEditorialDraftInterface;

  /**
   * Returns every draft stored for this session, failed runs included.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialDraftInterface[]
   *   The drafts, in version order.
   */
  public function drafts(): array;

  /**
   * Counts the drafts already stored for this session.
   */
  public function countDrafts(): int;

  /**
   * Numbers the draft about to be stored.
   *
   * @return string
   *   The next major version following the drafts already stored, as "N.0".
   */
  public function nextMajorVersion(): string;

  /**
   * Numbers a revision of an existing draft.
   *
   * @param string $version
   *   The version the revision starts from. Only its major matters, since
   *   the revision follows the highest minor stored under that major.
   *
   * @return string
   *   The next minor version under $version's major.
   */
  public function nextMinorVersion(string $version): string;

  /**
   * Lists the stored drafts with their provenance snapshots.
   *
   * A run that failed stores no field, and is not a draft the editor can
   * open, so it is left out.
   *
   * @return array
   *   One entry per draft, in version order: {name: "Draft N" or "Draft
   *   N.m", version: "N.m", context: snapshot array}.
   */
  public function listDrafts(): array;

  /**
   * Returns the fields and template id of one stored draft.
   *
   * @param string $version
   *   The draft version to look up, as listDrafts() reports it.
   *
   * @return array|null
   *   {fields: array, templateId: string|null}, or NULL when no draft carries
   *   that version. The template id is NULL when the draft's snapshot has no
   *   template.
   */
  public function getDraftContent(string $version): ?array;

  /**
   * Returns the whole record one drafting run stored.
   *
   * A run that failed stores a record too, so this reports what happened to a
   * version the editor cannot open. Use getDraftContent() to read a draft.
   *
   * @param string $version
   *   The version the run drafted.
   *
   * @return array|null
   *   {version, run, status, context, groups, schemaGroups, fields, error},
   *   or NULL when no run carries that version.
   */
  public function getDraftRun(string $version): ?array;

}
