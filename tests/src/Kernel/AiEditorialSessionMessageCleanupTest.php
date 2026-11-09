<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for document cleanup on session deletion.
 */
#[Group('oe_ai_assistant')]
class AiEditorialSessionMessageCleanupTest extends AiEditorialSessionKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('file', ['file_usage']);
  }

  /**
   * Tests that deleting a session removes its private context documents.
   */
  public function testSessionDeleteRemovesItsContextDocuments(): void {
    $media_storage = $this->container->get('entity_type.manager')->getStorage('media');
    $file_storage = $this->container->get('entity_type.manager')->getStorage('file');
    $user = $this->createUser();
    $session = $this->createSession($user);
    [$media, $file] = $this->createContextDocument('brief.txt', $session);

    $session->delete();

    $this->assertNull($media_storage->loadUnchanged((int) $media->id()));
    $this->assertNull($file_storage->loadUnchanged((int) $file->id()));
  }

  /**
   * Tests that deleting a session leaves the documents of other sessions.
   */
  public function testSessionDeleteLeavesOtherSessionsDocuments(): void {
    $media_storage = $this->container->get('entity_type.manager')->getStorage('media');
    $file_storage = $this->container->get('entity_type.manager')->getStorage('file');
    $user = $this->createUser();
    $session = $this->createSession($user);
    $other_session = $this->createSession($user);
    [$media, $file] = $this->createContextDocument('mine.txt', $session);
    [$other_media, $other_file] = $this->createContextDocument('theirs.txt', $other_session);

    $other_session->delete();

    $this->assertNotNull($media_storage->loadUnchanged((int) $media->id()));
    $this->assertNotNull($file_storage->loadUnchanged((int) $file->id()));
    $this->assertNull($media_storage->loadUnchanged((int) $other_media->id()));
    $this->assertNull($file_storage->loadUnchanged((int) $other_file->id()));

    $session->delete();

    $this->assertNull($media_storage->loadUnchanged((int) $media->id()));
    $this->assertNull($file_storage->loadUnchanged((int) $file->id()));
  }

  /**
   * Tests that deleting a session removes its private publishable assets.
   */
  public function testSessionDeleteRemovesItsPublishableAssets(): void {
    $media_storage = $this->container->get('entity_type.manager')->getStorage('media');
    $file_storage = $this->container->get('entity_type.manager')->getStorage('file');
    $user = $this->createUser();
    $session = $this->createSession($user);
    [$media, $file] = $this->createPublishableAsset('asset.png', $session);

    $session->delete();

    $this->assertNull($media_storage->loadUnchanged((int) $media->id()));
    $this->assertNull($file_storage->loadUnchanged((int) $file->id()));
  }

  /**
   * Tests that deleting a session leaves the publishable assets of others.
   */
  public function testSessionDeleteLeavesOtherSessionsPublishableAssets(): void {
    $media_storage = $this->container->get('entity_type.manager')->getStorage('media');
    $file_storage = $this->container->get('entity_type.manager')->getStorage('file');
    $user = $this->createUser();
    $session = $this->createSession($user);
    $other_session = $this->createSession($user);
    [$media, $file] = $this->createPublishableAsset('mine.png', $session);
    [$other_media, $other_file] = $this->createPublishableAsset('theirs.png', $other_session);

    $other_session->delete();

    $this->assertNotNull($media_storage->loadUnchanged((int) $media->id()));
    $this->assertNotNull($file_storage->loadUnchanged((int) $file->id()));
    $this->assertNull($media_storage->loadUnchanged((int) $other_media->id()));
    $this->assertNull($file_storage->loadUnchanged((int) $other_file->id()));

    $session->delete();

    $this->assertNull($media_storage->loadUnchanged((int) $media->id()));
    $this->assertNull($file_storage->loadUnchanged((int) $file->id()));
  }

  /**
   * Creates a private context document media item owned by a session.
   *
   * @return array{
   *   0: \Drupal\media\MediaInterface,
   *   1: \Drupal\file\FileInterface
   *   }
   *   The created media and file entities.
   */
  private function createContextDocument(string $filename, AiEditorialSessionInterface $session): array {
    $file = File::create([
      'filename' => $filename,
      'uri' => 'public://' . $filename,
      'status' => FileInterface::STATUS_PERMANENT,
    ]);
    $file->save();

    $media = Media::create([
      'bundle' => 'ai_context_document',
      'name' => $filename,
      'status' => 0,
      'oe_ai_session' => ['target_id' => $session->id()],
      'oe_ai_context_document' => [
        'target_id' => $file->id(),
      ],
    ]);
    $media->save();

    return [$media, $file];
  }

  /**
   * Creates a private publishable asset media item owned by a session.
   *
   * @return array{
   *   0: \Drupal\media\MediaInterface,
   *   1: \Drupal\file\FileInterface
   *   }
   *   The created media and file entities.
   */
  private function createPublishableAsset(string $filename, AiEditorialSessionInterface $session): array {
    $file = File::create([
      'filename' => $filename,
      'uri' => 'public://' . $filename,
      'status' => FileInterface::STATUS_PERMANENT,
    ]);
    $file->save();

    $media = Media::create([
      'bundle' => 'ai_publishable_asset',
      'name' => $filename,
      'status' => 0,
      'oe_ai_session' => ['target_id' => $session->id()],
      'oe_ai_publishable_asset' => [
        'target_id' => $file->id(),
      ],
    ]);
    $media->save();

    return [$media, $file];
  }

}
