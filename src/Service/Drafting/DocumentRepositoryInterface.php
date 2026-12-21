<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Service\Drafting;

use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\file\Upload\UploadedFileInterface;

/**
 * Manages the documents of one category attached to editorial sessions.
 *
 * A repository owns every storage detail of its document category (media
 * bundle, source field, upload directory) and is the only component allowed
 * to know them. A document references the session it belongs to. Callers
 * deal exclusively in sessions, uploads and serialized document items.
 */
interface DocumentRepositoryInterface {

  /**
   * Stores an uploaded file and attaches it to a session as a document.
   *
   * Saves the upload as a managed file and wraps it in a media entity that
   * references the session. If any step fails, the entities created so far
   * are deleted before the failure is rethrown.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session receiving the document.
   * @param \Drupal\file\Upload\UploadedFileInterface $upload
   *   The uploaded file, ready for the file upload handler.
   *
   * @return array<string, string|array<string, string|int>>
   *   The serialized document item.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\ActionException
   *   When the upload cannot be stored or fails validation.
   */
  public function add(AiEditorialSessionInterface $session, UploadedFileInterface $upload): array;

  /**
   * Lists the documents of a session in upload order.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session whose documents should be listed.
   *
   * @return array<int, array<string, string|array<string, string|int>>>
   *   The serialized document items.
   */
  public function list(AiEditorialSessionInterface $session): array;

  /**
   * Archives a document of the session.
   *
   * The media entity, its file and its extract are kept, so a draft that
   * used the document can still be amended from it. The document drops out
   * of list() and describe().
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session the document belongs to.
   * @param string $documentId
   *   The media entity ID of the document to remove.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\ActionException
   *   When the document does not belong to the session or is already
   *   archived.
   */
  public function remove(AiEditorialSessionInterface $session, string $documentId): void;

  /**
   * Describes the documents of a session for prompt injection.
   *
   * Each descriptor carries the serialized item plus the category, the
   * stored file name, the summary and the extracted text (NULL until the
   * pipeline stored one).
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session whose documents are described.
   *
   * @return array
   *   The document descriptors.
   */
  public function describe(AiEditorialSessionInterface $session): array;

  /**
   * Describes the archived documents of a session.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session whose archived documents are described.
   *
   * @return array
   *   The document descriptors, in the same shape as describe(), in upload
   *   order.
   */
  public function describeArchived(AiEditorialSessionInterface $session): array;

  /**
   * Runs the extraction pipeline on a document of the session.
   *
   * A no-op that reports the state when the document is in flight or done.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session the document belongs to.
   * @param string $documentId
   *   The media entity ID of the document.
   *
   * @return string
   *   The document state after the call.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\ActionException
   *   When the document does not belong to the session or is archived.
   */
  public function extract(AiEditorialSessionInterface $session, string $documentId): string;

  /**
   * Deletes every document of a session, archived or not, with their files.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session being deleted.
   */
  public function deleteForSession(AiEditorialSessionInterface $session): void;

  /**
   * Returns the file extensions the source field accepts.
   *
   * Read from the field configuration, so the app offers exactly what the
   * upload validators allow.
   *
   * @return string[]
   *   Lowercase extensions without a leading dot.
   */
  public function getAllowedExtensions(): array;

}
