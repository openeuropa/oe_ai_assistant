<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\oe_ai_assistant\Entity\ActivityType;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionActivityInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Exception\ActionException;
use Drupal\oe_ai_assistant\Service\Drafting\ContextDocumentRepository;
use Drupal\oe_ai_assistant\Service\Drafting\DocumentRepositoryBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Removing a context document archives it instead of deleting it.
 */
#[Group('oe_ai_assistant')]
class ContextDocumentArchiveTest extends AiEditorialSessionKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('file', ['file_usage']);
  }

  /**
   * Removing keeps the media and its file, but hides it from list().
   */
  public function testRemovingDocumentArchivesIt(): void {
    $session = $this->createSession($this->createUser());
    $media = $this->attachDocument($session, 'brief.txt');
    $fileId = $media->get('oe_ai_context_document')->target_id;

    $this->repository()->remove($session, (string) $media->id());

    $archived = $this->reloadMedia($media);
    $this->assertInstanceOf(MediaInterface::class, $archived, 'The media entity is kept.');
    $this->assertInstanceOf(FileInterface::class, File::load($fileId), 'The file is kept.');
    $this->assertFalse(
      $archived->get(DocumentRepositoryBase::ARCHIVED_FIELD)->isEmpty(),
      'The document is marked as archived.',
    );

    $this->assertSame([], $this->repository()->list($session), 'The sidebar no longer lists it.');
    $this->assertSame([], $this->repository()->describe($session), 'The live descriptors leave it out.');
    $this->assertSame(
      [(string) $media->id()],
      array_column($this->repository()->describeArchived($session), 'id'),
      'The archived descriptors carry it.',
    );

    $entries = $session->getLatestActivity(100);
    $last = end($entries);
    $this->assertInstanceOf(AiEditorialSessionActivityInterface::class, $last);
    $this->assertSame(ActivityType::DocumentRemoved, $last->getType());
    $this->assertSame('Document "brief.txt" removed.', $last->getMessage());
  }

  /**
   * An archived document can be neither removed again nor extracted.
   */
  public function testArchivedDocumentCannotBeRemovedOrExtractedAgain(): void {
    $session = $this->createSession($this->createUser());
    $media = $this->attachDocument($session, 'brief.txt');
    $this->repository()->remove($session, (string) $media->id());
    $activityCount = count($session->getLatestActivity(100));

    try {
      $this->repository()->remove($session, (string) $media->id());
      $this->fail('Removing an archived document must be refused.');
    }
    catch (ActionException $e) {
      $this->assertSame(404, $e->statusCode);
    }

    try {
      $this->repository()->extract($session, (string) $media->id());
      $this->fail('Extracting an archived document must be refused.');
    }
    catch (ActionException $e) {
      $this->assertSame(404, $e->statusCode);
    }

    $this->assertCount($activityCount, $session->getLatestActivity(100), 'No second removal is recorded.');
  }

  /**
   * Deleting a session deletes its documents and files, archived or not.
   */
  public function testDeletingSessionDeletesArchivedDocuments(): void {
    $session = $this->createSession($this->createUser());
    $live = $this->attachDocument($session, 'live.txt');
    $archived = $this->attachDocument($session, 'archived.txt');
    $liveFileId = $live->get('oe_ai_context_document')->target_id;
    $archivedFileId = $archived->get('oe_ai_context_document')->target_id;
    $this->repository()->remove($session, (string) $archived->id());

    $session->delete();

    $this->assertNull($this->reloadMedia($live), 'The live document is deleted.');
    $this->assertNull($this->reloadMedia($archived), 'The archived document is deleted.');
    $this->assertNull(File::load($liveFileId), 'The live document file is deleted.');
    $this->assertNull(File::load($archivedFileId), 'The archived document file is deleted.');
  }

  /**
   * The live and the archived descriptors never overlap.
   */
  public function testDescribeArchivedLeavesOutLiveDocuments(): void {
    $session = $this->createSession($this->createUser());
    $live = $this->attachDocument($session, 'live.txt');
    $archived = $this->attachDocument($session, 'archived.txt');
    $this->repository()->remove($session, (string) $archived->id());

    $this->assertSame(
      [(string) $archived->id()],
      array_column($this->repository()->describeArchived($session), 'id'),
    );
    $this->assertSame(
      [(string) $live->id()],
      array_column($this->repository()->describe($session), 'id'),
    );
  }

  /**
   * Returns the context document repository.
   */
  private function repository(): ContextDocumentRepository {
    return $this->container->get(ContextDocumentRepository::class);
  }

  /**
   * Loads a fresh copy of a media entity, or NULL once it's deleted.
   */
  private function reloadMedia(MediaInterface $media): ?MediaInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache([$media->id()]);
    $fresh = $storage->load($media->id());

    return $fresh instanceof MediaInterface ? $fresh : NULL;
  }

  /**
   * Attaches a small text document to the session.
   */
  private function attachDocument(AiEditorialSessionInterface $session, string $name): MediaInterface {
    file_put_contents('public://' . $name, 'contents');
    $file = File::create(['uri' => 'public://' . $name, 'filename' => $name, 'status' => 1]);
    $file->save();
    $media = Media::create([
      'bundle' => 'ai_context_document',
      'name' => $name,
      'status' => 0,
      'oe_ai_context_document' => ['target_id' => $file->id()],
      'oe_ai_session' => ['target_id' => $session->id()],
    ]);
    $media->save();

    return $media;
  }

}
