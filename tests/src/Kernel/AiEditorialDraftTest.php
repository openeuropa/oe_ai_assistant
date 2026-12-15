<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\oe_ai_assistant\Entity\AiEditorialDraftInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the ai_editorial_draft entity.
 */
#[Group('oe_ai_assistant')]
class AiEditorialDraftTest extends AiEditorialSessionKernelTestBase {

  /**
   * The getters return what the run stored.
   */
  public function testAccessorsReadTheRecord(): void {
    $session = $this->createSession($this->createUser());
    $record = [
      'version' => '1.0',
      'run' => 'draft_1.abcdef',
      'status' => 'failed',
      'context' => ['tone' => NULL, 'template' => NULL, 'documents' => []],
      'groups' => [['id' => 'main', 'status' => 'failed']],
      'schemaGroups' => [],
      'fields' => ['title' => 'The title'],
      'error' => 'The group could not be drafted.',
    ];

    $draft = $this->createDraft($session, '1.0', $record);
    $draft = $this->reload($draft);

    $this->assertSame((int) $session->id(), (int) $draft->getSession()->id());
    $this->assertSame('1.0', $draft->getVersion());
    $this->assertSame('failed', $draft->getStatus());
    $this->assertSame(['tone' => NULL, 'template' => NULL, 'documents' => []], $draft->getContext());
    $this->assertSame([['id' => 'main', 'status' => 'failed']], $draft->getGroups());
    $this->assertSame(['title' => 'The title'], $draft->getDraftedFields());
    $this->assertGreaterThan(0, $draft->getCreatedTime());
    $this->assertSame($record, $draft->getRecord());
  }

  /**
   * A session cannot hold two drafts under one version.
   */
  public function testSameVersionTwiceInOneSessionIsRefused(): void {
    $session = $this->createSession($this->createUser());
    $this->createDraft($session, '1.0', ['version' => '1.0', 'status' => 'drafted']);

    $this->expectException(EntityStorageException::class);
    $this->createDraft($session, '1.0', ['version' => '1.0', 'status' => 'drafted']);
  }

  /**
   * Two sessions can each store a draft under the same version.
   */
  public function testSameVersionInTwoSessionsIsAllowed(): void {
    $first = $this->createSession($this->createUser());
    $second = $this->createSession($this->createUser());

    $this->createDraft($first, '1.0', ['version' => '1.0', 'status' => 'drafted']);
    $this->createDraft($second, '1.0', ['version' => '1.0', 'status' => 'drafted']);

    $this->assertCount(1, $this->draftIdsOf($first));
    $this->assertCount(1, $this->draftIdsOf($second));
  }

  /**
   * Deleting a session deletes its drafts, and no other session's.
   */
  public function testDeletingTheSessionDeletesItsDrafts(): void {
    $deleted = $this->createSession($this->createUser());
    $kept = $this->createSession($this->createUser());
    $this->createDraft($deleted, '1.0', ['version' => '1.0', 'status' => 'drafted']);
    $this->createDraft($deleted, '2.0', ['version' => '2.0', 'status' => 'drafted']);
    $this->createDraft($kept, '1.0', ['version' => '1.0', 'status' => 'drafted']);
    $deletedId = (int) $deleted->id();

    $deleted->delete();

    $remaining = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_draft')
      ->loadMultiple();
    $this->assertCount(1, $remaining);
    $this->assertSame((int) $kept->id(), (int) reset($remaining)->getSession()->id());
    $this->assertSame([], $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_draft')
      ->loadByProperties(['session' => $deletedId]));
  }

  /**
   * Saves a draft of a session.
   */
  private function createDraft(AiEditorialSessionInterface $session, string $version, array $record): AiEditorialDraftInterface {
    $draft = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_draft')
      ->create([
        'session' => $session->id(),
        'version' => $version,
        'record' => json_encode($record),
      ]);
    $draft->save();

    return $draft;
  }

  /**
   * Loads a draft again from storage.
   */
  private function reload(AiEditorialDraftInterface $draft): AiEditorialDraftInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('ai_editorial_draft');
    $storage->resetCache([$draft->id()]);

    return $storage->load($draft->id());
  }

  /**
   * Returns the IDs of the drafts a session holds.
   */
  private function draftIdsOf(AiEditorialSessionInterface $session): array {
    return $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_draft')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('session', $session->id())
      ->execute();
  }

}
