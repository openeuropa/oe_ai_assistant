<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the drafts a content creation session stores and reads back.
 */
#[Group('oe_ai_assistant')]
class ContentCreationSessionDraftsTest extends AiEditorialSessionKernelTestBase {

  /**
   * The next major version follows the highest version stored.
   */
  public function testNextMajorVersionFollowsTheHighestStoredVersion(): void {
    $session = $this->createContentCreationSession();

    $session->recordDraft($this->record('1', 'drafted'));
    $session->recordDraft($this->record('2', 'drafted'));
    $session->recordDraft($this->record('9', 'drafted'));
    $session->recordDraft($this->record('10', 'drafted'));

    $this->assertSame('11.0', $session->nextMajorVersion());
  }

  /**
   * A session with no draft starts at 1.0.
   */
  public function testNextMajorVersionOfAnEmptySessionIsTheFirst(): void {
    $session = $this->createContentCreationSession();

    $this->assertSame('1.0', $session->nextMajorVersion());
  }

  /**
   * The next minor version follows the highest minor of its major.
   */
  public function testNextMinorVersionFollowsTheHighestMinorOfItsMajor(): void {
    $session = $this->createContentCreationSession();

    $session->recordDraft($this->record('1.0', 'drafted'));
    $session->recordDraft($this->record('1.1', 'drafted'));
    $session->recordDraft($this->record('1.2', 'drafted'));
    $session->recordDraft($this->record('2.0', 'drafted'));

    $this->assertSame('1.3', $session->nextMinorVersion('1.1'));
    $this->assertSame('2.1', $session->nextMinorVersion('2.0'));
  }

  /**
   * A failed run isn't listed as a draft, but its record is kept.
   */
  public function testListDraftsLeavesFailedRunsOut(): void {
    $session = $this->createContentCreationSession();

    $session->recordDraft($this->record('1.0', 'drafted'));
    $session->recordDraft($this->record('2.0', 'failed'));

    $listed = $session->listDrafts();
    $this->assertCount(1, $listed);
    $this->assertSame('1.0', $listed[0]['version']);
    $this->assertSame('Draft 1.0', $listed[0]['name']);
    $this->assertNull($session->getDraftContent('2.0'));
    $this->assertSame('failed', $session->getDraftRun('2.0')['status']);
    $this->assertSame(2, $session->countDrafts());
  }

  /**
   * The content of a draft is its fields and the template it was drafted on.
   */
  public function testGetDraftContentReturnsFieldsAndTemplate(): void {
    $session = $this->createContentCreationSession();
    $record = $this->record('1.0', 'drafted');
    $record['context']['template'] = ['id' => 'tpl', 'label' => 'Template'];
    $record['fields'] = ['title' => 'The title'];

    $session->recordDraft($record);

    $this->assertSame(
      ['fields' => ['title' => 'The title'], 'templateId' => 'tpl'],
      $session->getDraftContent('1.0'),
    );
  }

  /**
   * The version is stored normalized and found in either spelling.
   */
  public function testRecordDraftNormalizesTheVersion(): void {
    $session = $this->createContentCreationSession();

    $draft = $session->recordDraft($this->record('3', 'drafted'));

    $this->assertSame('3.0', $draft->getVersion());
    $this->assertSame('3.0', $session->getDraftRun('3')['version']);
    $this->assertSame('3.0', $session->getDraftRun('3.0')['version']);
    $this->assertNull($session->getDraftRun('4'));
  }

  /**
   * A run that stores its version twice cannot overwrite what it stored.
   *
   * A drafted record followed by a failed one under the same run would
   * otherwise leave the editor a stored record that disagrees with the card.
   */
  public function testSameRunStoringItsVersionTwiceIsRefused(): void {
    $session = $this->createContentCreationSession();
    $session->recordDraft($this->record('1.0', 'drafted'));

    $this->expectException(EntityStorageException::class);
    $session->recordDraft($this->record('1.0', 'failed'));
  }

  /**
   * Two runs that take the same version cannot both store it.
   */
  public function testAnotherRunUnderTakenVersionIsRefused(): void {
    $session = $this->createContentCreationSession();
    $session->recordDraft($this->record('1.0', 'drafted'));
    $other = $this->record('1.0', 'drafted');
    $other['run'] = 'draft_1.0.other';

    $this->expectException(EntityStorageException::class);
    $session->recordDraft($other);
  }

  /**
   * The drafts come back in version order, not in the order they were stored.
   */
  public function testDraftsAreSortedByVersion(): void {
    $session = $this->createContentCreationSession();

    $session->recordDraft($this->record('10.0', 'drafted'));
    $session->recordDraft($this->record('2.0', 'drafted'));
    $session->recordDraft($this->record('2.1', 'failed'));

    $versions = [];
    foreach ($session->drafts() as $draft) {
      $versions[] = $draft->getVersion();
    }
    $this->assertSame(['2.0', '2.1', '10.0'], $versions);
  }

  /**
   * Creates a content creation session.
   */
  private function createContentCreationSession(): ContentCreationSessionInterface {
    $session = $this->createSession($this->createUser());
    assert($session instanceof ContentCreationSessionInterface);

    return $session;
  }

  /**
   * Builds the record of one run, the way the drafting run writes it.
   */
  private function record(string $version, string $status): array {
    return [
      'version' => $version,
      'run' => 'draft_' . $version . '.abcdef',
      'status' => $status,
      'context' => ['tone' => NULL, 'template' => NULL, 'documents' => []],
      'groups' => [],
      'schemaGroups' => [],
      'fields' => $status === 'drafted' ? ['title' => 'Draft ' . $version] : [],
      'error' => $status === 'failed' ? 'The draft could not be written.' : '',
    ];
  }

}
