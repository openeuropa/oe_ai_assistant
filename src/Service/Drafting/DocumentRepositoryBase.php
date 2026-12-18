<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Service\Drafting;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\TypedData\FieldItemDataDefinition;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileInterface;
use Drupal\file\Plugin\Field\FieldType\FileItem;
use Drupal\file\Upload\FileUploadHandlerInterface;
use Drupal\file\Upload\UploadedFileInterface;
use Drupal\media\MediaInterface;
use Drupal\oe_ai_assistant\Entity\ActivityType;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Exception\ActionException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Base implementation of the session document lifecycle.
 *
 * A document is a media entity that references its editorial session, the
 * way a conversation message references its host. Adding a document creates
 * a media entity and an activity entry, and removing one archives the media
 * entity and adds a second entry. Each call writes its own rows, so
 * concurrent uploads never write the same row and need no lock. Concrete
 * repositories only declare the storage details of their document category
 * (media bundle, source field, category name).
 */
abstract class DocumentRepositoryBase implements DocumentRepositoryInterface {

  /**
   * The media field referencing the owning editorial session.
   */
  public const string SESSION_FIELD = 'oe_ai_session';

  /**
   * The media field recording when the editor removed the document.
   *
   * A removed document is archived, not deleted: a draft that used it can
   * still be amended from it. Empty while the document is attached.
   */
  public const string ARCHIVED_FIELD = 'oe_ai_archived';

  /**
   * Constructs the repository.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param \Drupal\file\Upload\FileUploadHandlerInterface $fileUploadHandler
   *   The file upload handler service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel.
   * @param \Drupal\oe_ai_assistant\Service\Drafting\DocumentExtractionProcessorInterface $processor
   *   The extraction processor behind the extract action.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly FileSystemInterface $fileSystem,
    protected readonly FileUploadHandlerInterface $fileUploadHandler,
    #[Autowire(service: 'logger.channel.oe_ai_assistant')]
    protected readonly LoggerInterface $logger,
    protected readonly DocumentExtractionProcessorInterface $processor,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * Gets the media bundle used for documents of this category.
   */
  abstract protected function getMediaBundle(): string;

  /**
   * Gets the media source field that stores the document file.
   */
  abstract protected function getSourceField(): string;

  /**
   * Gets the API document category served by the repository.
   */
  abstract protected function getCategory(): string;

  /**
   * Builds a bare source field item to read upload settings from.
   *
   * The file field type encapsulates the upload destination
   * (getUploadLocation) and the configured validators
   * (getUploadValidators). Building a bare item from the field
   * definition gives access to that API without creating an entity,
   * exactly as core's FileUploadLocationTrait does, so API uploads
   * behave like uploads through the field widget.
   *
   * @return \Drupal\file\Plugin\Field\FieldType\FileItem
   *   A bare item for the source field.
   */
  private function getSourceFieldItem(): FileItem {
    $definition = $this->entityTypeManager->getStorage('field_config')
      ->load('media.' . $this->getMediaBundle() . '.' . $this->getSourceField());

    return new FileItem(FieldItemDataDefinition::create($definition));
  }

  /**
   * {@inheritdoc}
   */
  public function add(AiEditorialSessionInterface $session, UploadedFileInterface $upload): array {
    // The file stays temporary until the media that owns it is saved: the
    // media's file field records a usage, and that flips it to permanent.
    // A failure before that leaves a temporary file cron reaps on its own.
    $managedFile = $this->saveUploadedFile($upload);

    try {
      // Name the media after the stored file: core may have renamed the
      // upload, for example to neutralise an insecure double extension.
      $media = $this->createMedia($session, $managedFile, $managedFile->getFilename());
    }
    catch (\Throwable $e) {
      $managedFile->delete();
      throw $e;
    }

    $session->recordActivity(
      ActivityType::DocumentAdded,
      'Document "%s" attached.',
      [$this->getFilename($media)],
    );

    return $this->serialize($media);
  }

  /**
   * {@inheritdoc}
   */
  public function list(AiEditorialSessionInterface $session): array {
    return array_map($this->serialize(...), $this->loadDocuments($session, FALSE));
  }

  /**
   * {@inheritdoc}
   */
  public function remove(AiEditorialSessionInterface $session, string $documentId): void {
    $media = $this->loadOwned($session, $documentId);
    $media->set(self::ARCHIVED_FIELD, $this->time->getRequestTime());
    $media->setNewRevision(FALSE);
    $media->save();

    $session->recordActivity(ActivityType::DocumentRemoved, 'Document "%s" removed.', [$this->getFilename($media)]);
  }

  /**
   * {@inheritdoc}
   */
  public function describe(AiEditorialSessionInterface $session): array {
    return array_map($this->describeMedia(...), $this->loadDocuments($session, FALSE));
  }

  /**
   * {@inheritdoc}
   */
  public function describeArchived(AiEditorialSessionInterface $session): array {
    return array_map($this->describeMedia(...), $this->loadDocuments($session, TRUE));
  }

  /**
   * {@inheritdoc}
   */
  public function extract(AiEditorialSessionInterface $session, string $documentId): string {
    return $this->processor->process($this->loadOwned($session, $documentId));
  }

  /**
   * {@inheritdoc}
   */
  public function deleteForSession(AiEditorialSessionInterface $session): void {
    foreach ($this->loadDocuments($session, NULL) as $media) {
      $this->deleteDocument($media);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getAllowedExtensions(): array {
    $extensions = (string) $this->getSourceFieldItem()->getFieldDefinition()->getSetting('file_extensions');

    return array_values(array_filter(preg_split('/\s+/', strtolower($extensions)) ?: []));
  }

  /**
   * Loads the documents of a session in upload order.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session whose documents to load.
   * @param bool|null $archived
   *   TRUE for archived documents only, FALSE for attached ones only, NULL
   *   for both.
   *
   * @return \Drupal\media\MediaInterface[]
   *   The document media entities.
   */
  private function loadDocuments(AiEditorialSessionInterface $session, ?bool $archived): array {
    if ($session->isNew()) {
      return [];
    }
    $storage = $this->entityTypeManager->getStorage('media');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('bundle', $this->getMediaBundle())
      ->condition(self::SESSION_FIELD, (int) $session->id())
      ->sort('mid');
    if ($archived === TRUE) {
      $query->exists(self::ARCHIVED_FIELD);
    }
    elseif ($archived === FALSE) {
      $query->notExists(self::ARCHIVED_FIELD);
    }
    $ids = $query->execute();

    return array_values(array_filter(
      $storage->loadMultiple($ids),
      static fn($media) => $media instanceof MediaInterface,
    ));
  }

  /**
   * Loads a document only when it is attached to the session.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\ActionException
   *   When the document does not exist, belongs elsewhere or is archived.
   */
  private function loadOwned(AiEditorialSessionInterface $session, string $documentId): MediaInterface {
    $media = $this->entityTypeManager->getStorage('media')->load($documentId);
    if ($media instanceof MediaInterface
      && $media->bundle() === $this->getMediaBundle()
      && (string) $media->get(self::SESSION_FIELD)->target_id === (string) $session->id()
      && $media->get(self::ARCHIVED_FIELD)->isEmpty()
    ) {
      return $media;
    }
    throw new ActionException(
      'invalid_request',
      'The document does not belong to this editorial session.',
      404,
    );
  }

  /**
   * Describes a document media entity for the drafting agents.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The document media entity.
   *
   * @return array
   *   The serialized item plus category, filename, summary and extract.
   */
  private function describeMedia(MediaInterface $media): array {
    $extract = trim((string) ($media->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value ?? ''));

    return $this->serialize($media) + [
      'category' => $this->getCategory(),
      'filename' => $this->getFilename($media),
      'summary' => trim((string) ($media->get(DocumentExtractionProcessorInterface::SUMMARY_FIELD)->value ?? '')),
      'extract' => $extract === '' ? NULL : $extract,
    ];
  }

  /**
   * Serializes a document media entity for API and UI bootstrap.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The document media entity.
   *
   * @return array
   *   The serialized document item.
   */
  protected function serialize(MediaInterface $media): array {
    $file = $this->getFile($media);
    $filename = $this->getFilename($media);
    $extension = pathinfo($filename, PATHINFO_EXTENSION);

    return [
      'id' => (string) $media->id(),
      'title' => (string) ($media->label() ?: $filename),
      'status' => (string) ($media->get(DocumentExtractionProcessorInterface::STATE_FIELD)->value ?? '')
        ?: DocumentExtractionProcessorInterface::STATE_SCHEDULED,
      'meta' => [
        'type' => $extension !== '' ? strtolower($extension) : 'file',
        'size' => $file instanceof FileInterface ? (int) $file->getSize() : 0,
      ],
    ];
  }

  /**
   * Saves an uploaded document as a managed file.
   *
   * @param \Drupal\file\Upload\UploadedFileInterface $upload
   *   The uploaded file.
   *
   * @return \Drupal\file\FileInterface
   *   The managed file entity.
   */
  private function saveUploadedFile(UploadedFileInterface $upload): FileInterface {
    // Destination and validators come from the source field configuration,
    // through the same field type API the file widget uses.
    $item = $this->getSourceFieldItem();
    $directory = $item->getUploadLocation();
    if (!$this->fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS,
    )) {
      $this->discardUpload($upload);
      throw new ActionException(
        'upload_failed',
        'The private document directory could not be prepared.',
        500,
      );
    }

    try {
      $result = $this->fileUploadHandler->handleFileUpload(
        $upload,
        $item->getUploadValidators(),
        $directory,
        FileExists::Rename,
      );
    }
    catch (\Throwable $e) {
      $this->logger->error('Document upload failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      $this->discardUpload($upload);
      throw new ActionException(
        'upload_failed',
        'The uploaded document could not be saved.',
        500,
      );
    }

    if ($result->hasViolations()) {
      $messages = [];
      foreach ($result->getViolations() as $violation) {
        $messages[] = (string) $violation->getMessage();
      }
      $this->discardUpload($upload);
      throw new ActionException(
        'invalid_request',
        implode(' ', $messages),
        400,
      );
    }

    return $result->getFile();
  }

  /**
   * Removes the staged copy of a rejected upload.
   *
   * A rejected upload never becomes a managed file, so nothing else cleans
   * up the temporary copy the request body was staged to.
   *
   * @param \Drupal\file\Upload\UploadedFileInterface $upload
   *   The rejected upload.
   */
  private function discardUpload(UploadedFileInterface $upload): void {
    $path = $upload->getRealPath();
    if ($path !== FALSE && file_exists($path)) {
      $this->fileSystem->unlink($path);
    }
  }

  /**
   * Creates the document media entity for a managed file.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session that owns the document.
   * @param \Drupal\file\FileInterface $file
   *   The managed file entity.
   * @param string $name
   *   The media name, taken from the stored filename.
   *
   * @return \Drupal\media\MediaInterface
   *   The saved media entity.
   */
  private function createMedia(AiEditorialSessionInterface $session, FileInterface $file, string $name): MediaInterface {
    $media = $this->entityTypeManager->getStorage('media')->create([
      'bundle' => $this->getMediaBundle(),
      'name' => $name,
      'status' => 0,
      self::SESSION_FIELD => ['target_id' => $session->id()],
      $this->getSourceField() => [
        'target_id' => $file->id(),
        'entity' => $file,
      ],
    ]);
    // The upload validators configured on the source field already ran in
    // saveUploadedFile(); this validates the reference itself.
    $violations = $media->get($this->getSourceField())->validate();
    if ($violations->count() > 0) {
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = (string) $violation->getMessage();
      }
      throw new ActionException(
        'invalid_request',
        implode(' ', $messages),
        400,
      );
    }

    $media->save();

    if (!$media instanceof MediaInterface) {
      throw new ActionException(
        'upload_failed',
        'The uploaded document could not be saved.',
        500,
      );
    }

    return $media;
  }

  /**
   * Deletes a document media entity together with its managed file.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The document media entity.
   */
  private function deleteDocument(MediaInterface $media): void {
    $file = $this->getFile($media);
    $media->delete();
    $file?->delete();
  }

  /**
   * Gets the stored file name of a document, falling back to its label.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The document media entity.
   *
   * @return string
   *   The file name.
   */
  private function getFilename(MediaInterface $media): string {
    return (string) ($this->getFile($media)?->getFilename() ?: $media->label());
  }

  /**
   * Gets the file referenced by a document media entity.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The document media entity.
   *
   * @return \Drupal\file\FileInterface|null
   *   The referenced file, if available.
   */
  private function getFile(MediaInterface $media): ?FileInterface {
    if (!$media->hasField($this->getSourceField())) {
      return NULL;
    }

    $file = $media->get($this->getSourceField())->entity;
    return $file instanceof FileInterface ? $file : NULL;
  }

}
