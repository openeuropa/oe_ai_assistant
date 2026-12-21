<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\Core\Lock\LockBackendInterface;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Service\Drafting\DocumentExtractionProcessorInterface;
use Drupal\oe_ai_assistant\Service\Drafting\DocumentRepositoryBase;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockResponse;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for the extraction processor.
 */
#[Group('oe_ai_assistant')]
class DocumentExtractionProcessorTest extends AiEditorialSessionKernelTestBase {

  use TikaMockTrait;

  /**
   * The fake Tika server.
   */
  private MockHandler $tika;

  /**
   * The session the test documents are attached to.
   */
  private ?AiEditorialSessionInterface $session = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['document_loader_tika']);
    $this->installSchema('file', ['file_usage']);
    // The Tika submodule ships no server URL, so point it at the mock.
    $this->config('document_loader_tika.settings')
      ->set('url', 'http://tika:9998')
      ->save();
    // The mock provider plugin only needs the ai module at runtime; the
    // test module's install hook is not run and not needed here. Enabling
    // rebuilds the container, so the Tika mock is installed afterwards.
    $this->enableModules(['oe_ai_assistant_test']);
    $this->tika = $this->mockTika();
    $this->config('ai.settings')
      ->set('default_providers', ['chat' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    MockAiProvider::reset();
  }

  /**
   * The session every test document is attached to.
   *
   * Creating a session builds the entity bundle info. That instantiates
   * EditorialSessionHooks and, through its document repository, the
   * extraction processor, which then holds the lock service the container
   * has at that moment. testHeldLockPreventsClaim() replaces the lock with
   * a refusing stub, so the session is created with the first document and
   * not in setUp().
   */
  private function session(): AiEditorialSessionInterface {
    return $this->session ??= $this->createSession($this->createUser());
  }

  /**
   * Creates a scheduled context document media with a text file.
   */
  private function createDocument(string $name = 'brief.txt'): MediaInterface {
    file_put_contents('public://' . $name, 'payload');
    $file = File::create(['uri' => 'public://' . $name, 'filename' => $name, 'status' => 1]);
    $file->save();
    $media = Media::create([
      'bundle' => 'ai_context_document',
      'name' => $name,
      'status' => 0,
      'oe_ai_context_document' => ['target_id' => $file->id()],
      'oe_ai_session' => ['target_id' => $this->session()->id()],
    ]);
    $media->save();
    return $media;
  }

  /**
   * Reloads a media entity from storage.
   */
  private function reload(MediaInterface $media): MediaInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache([$media->id()]);
    return $storage->load($media->id());
  }

  /**
   * The thread ID the given summary attempt of a document writes to.
   */
  private function summaryThread(MediaInterface $media, int $attempt): string {
    return sprintf(
      'document_summary.session_%s.media_%s.attempt_%d',
      $this->session()->id(),
      $media->id(),
      $attempt,
    );
  }

  /**
   * Every stored Neuron message, oldest first.
   *
   * @return \Drupal\ai_neuron\Entity\NeuronMessageInterface[]
   *   The rows.
   */
  private function neuronMessages(): array {
    $rows = $this->container->get('entity_type.manager')
      ->getStorage('neuron_message')
      ->loadMultiple();
    ksort($rows);

    return array_values($rows);
  }

  /**
   * The processor service.
   */
  private function processor(): DocumentExtractionProcessorInterface {
    return $this->container->get(DocumentExtractionProcessorInterface::class);
  }

  /**
   * Reads the stored state of a document.
   */
  private function stateOf(MediaInterface $media): string {
    return (string) $this->reload($media)->get(DocumentExtractionProcessorInterface::STATE_FIELD)->value;
  }

  /**
   * Tests that a full run stores the extract and the summary.
   */
  public function testFullRunEndsInDone(): void {
    $this->tika->append(new Response(200, [], 'Full text'));
    MockAiProvider::enqueue(new MockResponse('A brief summary.'));
    $media = $this->createDocument();
    $revisions = $this->countRevisions($media);

    $state = $this->processor()->process($media);

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $state);
    $fresh = $this->reload($media);
    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->stateOf($fresh));
    $this->assertSame('Full text', $fresh->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
    $this->assertSame('A brief summary.', $fresh->get(DocumentExtractionProcessorInterface::SUMMARY_FIELD)->value);
    $this->assertSame($revisions, $this->countRevisions($media));
  }

  /**
   * Tests that removing a document mid-extraction keeps it archived.
   *
   * The editor removes the document while Tika is still reading it. The run
   * goes on to the end, and the document must stay archived afterwards.
   */
  public function testArchiveDuringExtractionSticks(): void {
    $media = $this->createDocument();
    $this->tika->append(function () use ($media): Response {
      $copy = $this->container->get('entity_type.manager')->getStorage('media')->loadUnchanged($media->id());
      $copy->set(DocumentRepositoryBase::ARCHIVED_FIELD, 1700000000);
      $copy->save();

      return new Response(200, [], 'Full text');
    });
    MockAiProvider::enqueue(new MockResponse('A brief summary.'));

    $state = $this->processor()->process($media);

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $state);
    $fresh = $this->reload($media);
    $this->assertSame('Full text', $fresh->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
    $this->assertSame('A brief summary.', $fresh->get(DocumentExtractionProcessorInterface::SUMMARY_FIELD)->value);
    $this->assertSame('1700000000', (string) $fresh->get(DocumentRepositoryBase::ARCHIVED_FIELD)->value);
  }

  /**
   * Tests that the extract reaches the summary agent, capped in length.
   */
  public function testSummarizeSendsTheCappedExtractToTheSummaryAgent(): void {
    $long = str_repeat('a', 60010);
    $this->tika->append(new Response(200, [], $long));
    MockAiProvider::enqueue(new MockResponse('A brief summary.'));
    $media = $this->createDocument();

    $this->processor()->process($media);

    $log = MockAiProvider::getCallLog();
    $this->assertCount(1, $log);
    // The cap is 60000 characters (MAX_PROMPT_CHARS); the extract here is
    // longer, so a dropped cap would send it in full.
    $this->assertSame(mb_substr($long, 0, 60000), $log[0]['messages'][0]['text']);
    $this->assertStringContainsString('summarise', strtolower($log[0]['system_prompt']));
  }

  /**
   * Tests that a summary never leaves a row in Neuron's workflow store.
   *
   * A failed run leaves its partition behind, and the only sweep of one is
   * a later run under the same workflow ID. Every summary attempt opens a
   * thread of its own, so no such run ever comes. The processor therefore
   * keeps the workflow state of this run in memory, and the table stays
   * empty whatever the outcome.
   */
  public function testSummarizeLeavesNoWorkflowStoreRow(): void {
    $this->tika->append(new Response(200, [], 'Full text'));
    MockAiProvider::enqueue(new MockResponse('A brief summary.'));
    $media = $this->createDocument();

    $this->processor()->process($media);

    $this->assertSame(0, (int) $this->container->get('database')
      ->select('neuron_workflow_store')
      ->countQuery()
      ->execute()
      ->fetchField());

    $this->tika->append(new Response(200, [], 'Full text again'));
    MockAiProvider::enqueue(new MockResponse(error: new \RuntimeException('Provider down.')));
    $failing = $this->createDocument('brief2.txt');

    $this->processor()->process($failing);

    $this->assertSame(0, (int) $this->container->get('database')
      ->select('neuron_workflow_store')
      ->countQuery()
      ->execute()
      ->fetchField());
  }

  /**
   * Tests that the summary rows belong to the document's session.
   *
   * The session's history page loads every neuron_message row that names
   * the session and sums the tokens per thread. Unless the summary rows
   * record the session, the call the editor paid for shows up nowhere and
   * counts for nothing.
   */
  public function testSummaryRunsUnderTheSessionThread(): void {
    $this->tika->append(new Response(200, [], 'Full text'));
    MockAiProvider::enqueue(new MockResponse('A brief summary.', tokenUsage: [
      'input' => 1200,
      'output' => 80,
    ]));
    $media = $this->createDocument();

    $this->processor()->process($media);

    $thread = $this->summaryThread($media, 1);
    $rows = $this->neuronMessages();
    $this->assertCount(2, $rows);
    foreach ($rows as $row) {
      $this->assertSame($thread, (string) $row->get('thread_id')->value);
      $this->assertSame($this->session()->id(), $row->get('oe_ai_session')->target_id);
      $this->assertSame('document_summary', (string) $row->get('agent_id')->value);
    }
    $this->assertSame([$thread], array_keys($this->session()->conversationThreads()));

    $this->assertNull($rows[0]->get('tokens_total')->value);
    $this->assertSame(1280, (int) $rows[1]->get('tokens_total')->value);
  }

  /**
   * Tests that a second run opens the next attempt instead of resuming.
   *
   * Resuming the first attempt's thread would send its extract to the
   * provider again and charge the session for it twice.
   */
  public function testSecondRunOpensTheNextAttemptThread(): void {
    $this->tika->append(new Response(200, [], 'Full text'));
    MockAiProvider::enqueue(new MockResponse('A brief summary.'));
    $media = $this->createDocument();
    $this->processor()->process($media);

    $media = $this->reload($media);
    $this->processor()->schedule($media);
    $media->save();
    $this->tika->append(new Response(200, [], 'Replaced text'));
    MockAiProvider::enqueue(new MockResponse('Another summary.'));

    $this->processor()->process($this->reload($media));

    $this->assertSame(
      [$this->summaryThread($media, 1), $this->summaryThread($media, 2)],
      array_keys($this->session()->conversationThreads()),
    );
    $log = MockAiProvider::getCallLog();
    $this->assertCount(2, $log);
    $this->assertCount(1, $log[1]['messages']);
    $this->assertSame('Replaced text', $log[1]['messages'][0]['text']);
  }

  /**
   * Tests that a document naming no session is never summarised.
   */
  public function testDocumentWithoutSessionEndsInError(): void {
    $this->tika->append(new Response(200, [], 'Full text'));
    $media = $this->createDocument();
    $media->set('oe_ai_session', NULL);
    $media->save();

    $state = $this->processor()->process($media);

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_ERROR, $state);
    $this->assertSame([], MockAiProvider::getCallLog());
    $this->assertSame([], $this->neuronMessages());
  }

  /**
   * Tests that a provider failure keeps the extract and ends in error.
   */
  public function testProviderFailureKeepsExtract(): void {
    $this->tika->append(new Response(200, [], 'Full text'));
    MockAiProvider::enqueue(new MockResponse(error: new \RuntimeException('Provider down.')));
    $media = $this->createDocument();

    $state = $this->processor()->process($media);

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_ERROR, $state);
    $fresh = $this->reload($media);
    $this->assertSame('Full text', $fresh->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
    $this->assertTrue($fresh->get(DocumentExtractionProcessorInterface::SUMMARY_FIELD)->isEmpty());
  }

  /**
   * Tests that every accepted extension goes through the loader as text.
   */
  #[DataProvider('extensionProvider')]
  public function testExtractsAcceptedExtensions(string $name): void {
    $this->tika->append(new Response(200, [], "Extracted\n"));
    MockAiProvider::enqueue(new MockResponse('Summary.'));
    $media = $this->createDocument($name);

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->processor()->process($media));
    $this->assertSame('Extracted', $this->reload($media)->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
    $this->assertSame('text/plain', $this->tika->getLastRequest()->getHeaderLine('Accept'));
  }

  /**
   * The accepted source field extensions.
   */
  public static function extensionProvider(): array {
    return [
      'plain text' => ['brief.txt'],
      'markdown' => ['brief.md'],
      'legacy word' => ['brief.doc'],
      'word' => ['brief.docx'],
      'pdf' => ['brief.pdf'],
    ];
  }

  /**
   * Tests that Word bookmark markers are stripped from the text.
   */
  public function testStripsBookmarkMarkers(): void {
    $this->tika->append(new Response(200, [], "[bookmark: _Toc0]Title\nBody [bookmark: _abc] text"));
    MockAiProvider::enqueue(new MockResponse('Summary.'));
    $media = $this->createDocument('brief.docx');

    $this->processor()->process($media);

    $this->assertSame("Title\nBody  text", $this->reload($media)->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
  }

  /**
   * Tests that an unsupported extension fails before any request.
   */
  public function testUnsupportedExtensionEndsInError(): void {
    $media = $this->createDocument('brief.zip');

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_ERROR, $this->processor()->process($media));
    $this->assertNull($this->tika->getLastRequest());
  }

  /**
   * Tests that a loader failure ends in error with both fields empty.
   */
  public function testLoaderFailureEndsInError(): void {
    $this->tika->append(new Response(500, [], ''));
    $media = $this->createDocument();

    $state = $this->processor()->process($media);

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_ERROR, $state);
    $this->assertTrue($this->reload($media)->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->isEmpty());
  }

  /**
   * Tests that in-flight and done documents are not claimed.
   */
  public function testInFlightAndDoneAreNoOps(): void {
    $states = [
      DocumentExtractionProcessorInterface::STATE_EXTRACTING,
      DocumentExtractionProcessorInterface::STATE_SUMMARIZING,
      DocumentExtractionProcessorInterface::STATE_DONE,
    ];
    foreach ($states as $state) {
      $media = $this->createDocument($state . '.txt');
      $media->set(DocumentExtractionProcessorInterface::STATE_FIELD, $state)->save();

      $this->assertSame($state, $this->processor()->process($media));
      $this->assertNull($this->tika->getLastRequest());
    }
  }

  /**
   * Tests that a stale in-flight document is reclaimed on request.
   */
  public function testReclaimRestartsInFlightDocument(): void {
    $this->tika->append(new Response(200, [], 'Again'));
    MockAiProvider::enqueue(new MockResponse('Summary again.'));
    $media = $this->createDocument();
    $media->set(DocumentExtractionProcessorInterface::STATE_FIELD, DocumentExtractionProcessorInterface::STATE_EXTRACTING)->save();

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->processor()->process($media, TRUE));

    $this->assertSame('Again', $this->reload($media)->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
  }

  /**
   * Tests that a retry with a stored extract skips the loader.
   */
  public function testRetryWithExtractSkipsLoader(): void {
    $media = $this->createDocument();
    $media->set(DocumentExtractionProcessorInterface::EXTRACT_FIELD, 'Kept')->set(DocumentExtractionProcessorInterface::STATE_FIELD, DocumentExtractionProcessorInterface::STATE_ERROR)->save();
    MockAiProvider::enqueue(new MockResponse('Summary of kept.'));

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->processor()->process($media));

    $this->assertNull($this->tika->getLastRequest());
    $fresh = $this->reload($media);
    $this->assertSame('Kept', $fresh->get(DocumentExtractionProcessorInterface::EXTRACT_FIELD)->value);
    $this->assertSame('Summary of kept.', $fresh->get(DocumentExtractionProcessorInterface::SUMMARY_FIELD)->value);
  }

  /**
   * Tests that an unavailable lock prevents the claim.
   *
   * The core lock lets the same process re-acquire its own lock, so a
   * refusing backend stands in for the concurrent claimer.
   */
  public function testHeldLockPreventsClaim(): void {
    // The stub must be in place before any save instantiates the processor.
    $this->container->set('lock', new class() implements LockBackendInterface {

      /**
       * {@inheritdoc}
       */
      public function acquire($name, $timeout = 30.0) {
        return FALSE;
      }

      /**
       * {@inheritdoc}
       */
      public function lockMayBeAvailable($name) {
        return FALSE;
      }

      /**
       * {@inheritdoc}
       */
      public function wait($name, $delay = 30) {
        return TRUE;
      }

      /**
       * {@inheritdoc}
       */
      public function release($name) {}

      /**
       * {@inheritdoc}
       */
      public function releaseAll($lockId = NULL) {}

      /**
       * {@inheritdoc}
       */
      public function getLockId() {
        return 'test';
      }

    });
    $media = $this->createDocument();

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_SCHEDULED, $this->processor()->process($media));
    $this->assertNull($this->tika->getLastRequest());
  }

  /**
   * Tests that a document already deleted is not claimed.
   */
  public function testDeletedDocumentIsNotClaimed(): void {
    $media = $this->createDocument();
    $media->delete();

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_SCHEDULED, $this->processor()->process($media));
    $this->assertNull($this->tika->getLastRequest());
  }

  /**
   * Tests that cron processes resting documents and reclaims stale ones.
   */
  public function testCronProcessesPendingDocuments(): void {
    $scheduled = $this->createDocument('scheduled.txt');
    $stale = $this->createDocument('stale.txt');
    $stale->set(DocumentExtractionProcessorInterface::STATE_FIELD, DocumentExtractionProcessorInterface::STATE_EXTRACTING)->save();
    $recent = $this->createDocument('recent.txt');
    $recent->set(DocumentExtractionProcessorInterface::STATE_FIELD, DocumentExtractionProcessorInterface::STATE_SUMMARIZING)->save();
    $done = $this->createDocument('done.txt');
    $done->set(DocumentExtractionProcessorInterface::STATE_FIELD, DocumentExtractionProcessorInterface::STATE_DONE)->save();

    // Age the stale document past the threshold.
    $this->container->get('database')->update('media_field_data')
      ->fields(['changed' => time() - 3600])
      ->condition('mid', $stale->id())
      ->execute();

    $this->tika->append(new Response(200, [], 'One'));
    $this->tika->append(new Response(200, [], 'Two'));
    MockAiProvider::enqueue(new MockResponse('Summary one.'));
    MockAiProvider::enqueue(new MockResponse('Summary two.'));

    $this->container->get('module_handler')->invoke('oe_ai_assistant', 'cron');

    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->stateOf($scheduled));
    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->stateOf($stale));
    $this->assertSame(DocumentExtractionProcessorInterface::STATE_SUMMARIZING, $this->stateOf($recent));
    $this->assertSame(DocumentExtractionProcessorInterface::STATE_DONE, $this->stateOf($done));
    $this->assertTrue(MockAiProvider::isEmpty());
  }

  /**
   * Tests that a document deleted during a run is left alone.
   *
   * The editor can remove a document while its extraction is running. The
   * run must not write to the gone entity, call the model for it, or log
   * a failure.
   */
  public function testDeletedDocumentStopsTheRunQuietly(): void {
    $media = $this->createDocument();
    $id = $media->id();
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    // The Tika call is where a slow run spends its time: delete the
    // document while it is in flight.
    $this->tika->append(function () use ($storage, $id) {
      $storage->load($id)->delete();
      return new Response(200, [], 'Full text');
    });
    MockAiProvider::enqueue(new MockResponse('A brief summary.'));

    $this->processor()->process($media);

    $storage->resetCache([$id]);
    $this->assertNull($storage->load($id), 'The document stays deleted.');
    $this->assertSame(0, $this->countRevisions($media), 'No revision row is written for a deleted document.');
    $this->assertCount(0, MockAiProvider::getCallLog(), 'The model is not called for a deleted document.');
  }

  /**
   * Counts the revisions of a media entity.
   */
  private function countRevisions(MediaInterface $media): int {
    return (int) $this->container->get('entity_type.manager')->getStorage('media')->getQuery()
      ->accessCheck(FALSE)
      ->allRevisions()
      ->condition('mid', $media->id())
      ->count()
      ->execute();
  }

}
