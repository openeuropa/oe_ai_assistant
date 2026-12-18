<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\ai_neuron\Agent\NeuronAgentManagerInterface;
use Drupal\ai_neuron\Tools\NeuronToolManagerInterface;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface;
use Drupal\oe_ai_assistant\Service\Drafting\ContextDocumentRepository;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockResponse;
use Drupal\taxonomy\Entity\Term;
use NeuronAI\Agent\AgentState;
use NeuronAI\Chat\Messages\UserMessage;

/**
 * Drives one whole turn of an editorial session that amends a draft.
 *
 * Mirrors DraftingTurnTest's shape: the turn runs the agent the chat
 * endpoint runs, so this covers the model, the deferred call, the
 * amend_content workflow and the group drafter together.
 *
 * @group oe_ai_assistant
 */
class AmendingTurnTest extends AiEditorialSessionKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->enableModules([
      'entity_reference_revisions',
      'paragraphs',
      'link',
      'inline_entity_form',
      'oe_ai_assistant_test',
    ]);
    $this->installEntitySchema('paragraph');
    $this->installConfig(['oe_ai_assistant_test']);
    $this->config('ai.settings')
      ->set('default_providers', [
        'chat_with_tools' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model'],
        'chat_with_structured_response' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model'],
      ])
      ->save();
  }

  /**
   * A turn amends a draft into the next minor version, redrafting every group.
   */
  public function testTurnAmendsDraftIntoTheNextMinorVersion(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    $this->enqueueAmend('1.0');
    $state = $this->turn($session, 'Make the title punchier.');

    $this->assertSame('Draft 1.1 is ready.', $state->getMessage()?->getContent());

    $results = $session->conversationToolResults();
    $this->assertCount(2, $results);
    $this->assertSame('drafting_amend_draft', $results[1]['name']);
    $this->assertSame(
      ['draft' => 'Draft 1.1', 'version' => '1.1', 'amends' => '1.0'],
      $results[1]['result'],
    );

    $this->assertSame('1.0', $session->getDraftRun('1.1')['amends']);
    $this->assertNotSame([], $session->getDraftRun('1.1')['schemaGroups']);

    // Every value here comes from the amendment's own answers (T2, S2, B2),
    // so neither group was quietly carried over from draft 1.0 instead of
    // being redrafted.
    $this->assertSame([
      'title' => [['value' => 'T2']],
      'field_teaser' => [['value' => 'S2']],
      'field_content_paragraphs' => [
        [
          'field_text_body' => [['value' => '<p>B2</p>']],
          'type' => [['target_id' => 'text_block']],
        ],
      ],
    ], $session->getDraftContent('1.1')['fields']);
  }

  /**
   * Amending tells the drafter what the editor asked for in this turn.
   *
   * The group drafter sees none of the editorial conversation, only the
   * task it is handed. Without the brief passed explicitly, it has no
   * request to act on and either leaves the field as it is or invents a
   * change nobody asked for.
   */
  public function testAmendingTellsTheDrafterWhatTheEditorAskedForInThisTurn(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    $this->enqueueAmend('1.0', ['main_fields'], 'Change the title to Zeus is a king.');
    $this->turn($session, 'Change the title to Zeus is a king.');

    $threads = $session->conversationThreads();
    $mainFieldsThreads = preg_grep(
      '@\.amend_1\.1\.[A-Za-z0-9_-]{6}\.group_main_fields$@',
      array_keys($threads),
    );
    $this->assertCount(1, $mainFieldsThreads, 'One thread drafted main_fields for the amendment.');
    $task = (string) ($threads[reset($mainFieldsThreads)][0]->getContent()[0]['content'] ?? '');

    $this->assertStringContainsString('What the editor asked for:', $task);
    $this->assertStringContainsString('Change the title to Zeus is a king.', $task);
  }

  /**
   * Two amend calls in one reply each get their own run and their own thread.
   */
  public function testTwoAmendCallsInOneReplyEachGetTheirOwnRun(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    MockAiProvider::enqueue($this->twoAmendCalls('call_1', 'call_2', '1.0'));
    MockAiProvider::enqueue(new MockResponse(text: self::AMENDED_MAIN_FIELDS));
    MockAiProvider::enqueue(new MockResponse(text: self::AMENDED_PARAGRAPHS));
    MockAiProvider::enqueue(new MockResponse(text: self::AMENDED_MAIN_FIELDS));
    MockAiProvider::enqueue(new MockResponse(text: self::AMENDED_PARAGRAPHS));
    MockAiProvider::enqueue(new MockResponse(text: 'Drafts 1.1 and 1.2 are ready.'));

    $this->turn($session, 'Amend it twice.');

    $results = $session->conversationToolResults();
    $this->assertCount(3, $results);
    $this->assertSame('1.1', $results[1]['result']['version']);
    $this->assertSame('1.2', $results[2]['result']['version']);

    // The second call reads nextMinorVersion() after the first has stored
    // its draft, so the two amendments take 1.1 and 1.2 and their drafters
    // run in threads named after separate runs. Sharing a run would let the
    // second amendment's drafters continue the first one's conversation.
    $threads = array_keys($session->conversationThreads());
    $this->assertCount(1, preg_grep(
      sprintf('@\\.amend_1\\.1\\.[A-Za-z0-9_-]{6}\\.group_main_fields$@'),
      $threads,
    ));
    $this->assertCount(1, preg_grep(
      sprintf('@\\.amend_1\\.2\\.[A-Za-z0-9_-]{6}\\.group_main_fields$@'),
      $threads,
    ));
  }

  /**
   * Naming a group amends only it; every other group keeps its source values.
   */
  public function testAmendingNamedGroupsCarriesTheRest(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    $this->enqueueAmend('1.0', ['main_fields']);
    $this->turn($session, 'Just punch up the title.');

    // main_fields was redrafted; field_content_paragraphs kept the seed
    // draft's own value rather than being reset or redrafted.
    $this->assertSame([
      'title' => [['value' => 'T2']],
      'field_teaser' => [['value' => 'S2']],
      'field_content_paragraphs' => [
        [
          'field_text_body' => [['value' => '<p>B</p>']],
          'type' => [['target_id' => 'text_block']],
        ],
      ],
    ], $session->getDraftContent('1.1')['fields']);

    $groups = (array) $session->getDraftRun('1.1')['groups'];
    $carried = array_values(array_filter(
      $groups,
      static fn (array $group): bool => $group['id'] === 'field_content_paragraphs',
    ));
    $this->assertSame('carried', $carried[0]['status']);
  }

  /**
   * A revision keeps the tone of the draft it amends.
   */
  public function testAmendmentKeepsTheSourceTone(): void {
    $formal = Term::create([
      'vid' => 'oe_ai_tone',
      'name' => 'Formal',
      'field_oe_ai_prompt' => 'Use institutional language.',
    ]);
    $formal->save();
    $casual = Term::create([
      'vid' => 'oe_ai_tone',
      'name' => 'Casual',
      'field_oe_ai_prompt' => 'Keep it light.',
    ]);
    $casual->save();

    $session = $this->createSession($this->createUser());
    $session->set('tone', $formal->id())->save();

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    $session->set('tone', $casual->id())->save();
    // brief() is cached per object; a real turn loads the session fresh.
    $session = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->loadUnchanged($session->id());

    MockAiProvider::reset();
    $this->enqueueAmend('1.0');
    $this->turn($session, 'Make the title punchier.');

    $this->assertSame('Formal', $session->getDraftRun('1.1')['context']['tone']['label']);

    $drafterPrompts = array_filter(
      array_column(MockAiProvider::getCallLog(), 'system_prompt'),
      static fn (string $prompt): bool => str_contains($prompt, 'You are a content generator'),
    );
    $this->assertNotEmpty($drafterPrompts);
    foreach ($drafterPrompts as $prompt) {
      $this->assertStringContainsString('- Tone: Formal', $prompt);
    }
  }

  /**
   * The draft context adds documents attached after the draft.
   *
   * An amend may use what the editor attached since, for example "add the
   * figures from the new document", on top of what the draft used.
   */
  public function testDraftContextAddsLaterDocuments(): void {
    $this->installSchema('file', ['file_usage']);
    $session = $this->createSession($this->createUser());
    $drafted = $this->attachDocument($session, 'drafted.txt');
    $context = [
      'tone' => ['id' => '1', 'label' => 'Formal', 'prompt' => 'Be formal.'],
      'template' => NULL,
      'documents' => [['id' => $drafted->id()]],
    ];
    $later = $this->attachDocument($session, 'later.txt');

    $draftSession = $this->reloadSession($session)->withDraftContext($context);

    $this->assertSame(
      [(string) $drafted->id(), (string) $later->id()],
      $this->documentIds($draftSession->getDocuments()),
    );
    $this->assertSame('Formal', $draftSession->getTone()['label']);
  }

  /**
   * The draft context brings back a document archived after the draft.
   */
  public function testDraftContextBringsBackArchivedSnapshotDocuments(): void {
    $this->installSchema('file', ['file_usage']);
    $session = $this->createSession($this->createUser());
    $kept = $this->attachDocument($session, 'kept.txt');
    $archived = $this->attachDocument($session, 'archived.txt');
    $context = [
      'tone' => NULL,
      'template' => NULL,
      'documents' => [['id' => $kept->id()], ['id' => $archived->id()]],
    ];
    $this->archive($session, $archived);

    $draftSession = $this->reloadSession($session)->withDraftContext($context);

    $this->assertSame(
      [(string) $kept->id(), (string) $archived->id()],
      $this->documentIds($draftSession->getDocuments()),
    );
    $this->assertSame([], $draftSession->getArchivedDocuments());
  }

  /**
   * An archived document the draft never used stays off limits.
   */
  public function testDraftContextKeepsUnusedArchivedDocumentsOffLimits(): void {
    $this->installSchema('file', ['file_usage']);
    $session = $this->createSession($this->createUser());
    $used = $this->attachDocument($session, 'used.txt');
    $unused = $this->attachDocument($session, 'unused.txt');
    $this->archive($session, $unused);
    $context = [
      'tone' => NULL,
      'template' => NULL,
      'documents' => [['id' => $used->id()]],
    ];

    $draftSession = $this->reloadSession($session)->withDraftContext($context);

    $this->assertSame([(string) $used->id()], $this->documentIds($draftSession->getDocuments()));
    $this->assertSame([(string) $unused->id()], $this->documentIds($draftSession->getArchivedDocuments()));
  }

  /**
   * A snapshot document that no longer exists at all is skipped.
   *
   * Removing a document used to delete it, so drafts stored back then can
   * name a document that no longer exists.
   */
  public function testDraftContextSkipsSnapshotDocumentsThatNoLongerExist(): void {
    $this->installSchema('file', ['file_usage']);
    $session = $this->createSession($this->createUser());
    $live = $this->attachDocument($session, 'live.txt');
    $context = [
      'tone' => NULL,
      'template' => NULL,
      'documents' => [['id' => '999999']],
    ];

    $draftSession = $this->reloadSession($session)->withDraftContext($context);

    $this->assertSame([(string) $live->id()], $this->documentIds($draftSession->getDocuments()));
  }

  /**
   * A session that isn't a draft copy lists only attached documents.
   *
   * The editorial agent calls context_get_session_documents too, and its
   * tool results stay in the editorial thread, so archived documents
   * mustn't show up there.
   */
  public function testPlainSessionListsOnlyLiveDocuments(): void {
    $this->installSchema('file', ['file_usage']);
    $session = $this->createSession($this->createUser());
    $live = $this->attachDocument($session, 'live.txt');
    $archived = $this->attachDocument($session, 'archived.txt');
    $this->archive($session, $archived);

    $fresh = $this->reloadSession($session);

    $this->assertSame([(string) $live->id()], $this->documentIds($fresh->getDocuments()));
    $this->assertSame([(string) $archived->id()], $this->documentIds($fresh->getArchivedDocuments()));
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_get_session_documents',
      ['session' => $fresh],
    );
    $listed = json_decode((string) $tool(), TRUE)['documents'];
    $this->assertSame([(string) $live->id()], $this->documentIds($listed));
  }

  /**
   * Naming only groups absent from the draft's schema fails cleanly.
   */
  public function testAmendingOnlyUnknownGroupNamesReportsFailureWithoutDrafting(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    MockAiProvider::enqueue($this->amendCall('call_1', '1.0', ['no_such_group']));
    MockAiProvider::enqueue(new MockResponse(text: 'That group does not exist.'));

    $this->turn($session, 'Fix the no_such_group field.');

    $results = $session->conversationToolResults();
    $this->assertSame(
      [
        'error' => 'Draft 1.0 has no group(s) named no_such_group. Available'
        . ' groups: main_fields, field_content_paragraphs.',
        'amends' => '1.0',
        'status' => 'failed',
      ],
      $results[1]['result'],
    );
    // No new draft was stored, and draft 1.0 itself is untouched.
    $this->assertSame(['Draft 1.0'], array_column($session->listDrafts(), 'name'));
  }

  /**
   * Naming one real group and one unknown one fails without amending either.
   */
  public function testAmendingMixOfKnownAndUnknownGroupNamesReportsFailureWithoutDrafting(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    MockAiProvider::enqueue($this->amendCall('call_1', '1.0', ['main_fields', 'no_such_group']));
    MockAiProvider::enqueue(new MockResponse(text: 'That group does not exist.'));

    $this->turn($session, 'Fix the title and the no_such_group field.');

    $results = $session->conversationToolResults();
    $this->assertSame(
      [
        'error' => 'Draft 1.0 has no group(s) named no_such_group. Available'
        . ' groups: main_fields, field_content_paragraphs.',
        'amends' => '1.0',
        'status' => 'failed',
      ],
      $results[1]['result'],
    );
    // Neither group was amended: no new draft was stored at all.
    $this->assertSame(['Draft 1.0'], array_column($session->listDrafts(), 'name'));
  }

  /**
   * A group that never matches its schema fails the amendment and records why.
   */
  public function testAmendingGroupThatNeverMatchesFailsAndRecordsNoHeaderError(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    $this->enqueueTurn();
    $this->turn($session, 'Please draft it, go ahead.');

    MockAiProvider::reset();
    MockAiProvider::enqueue($this->amendCall('call_1', '1.0'));
    // The first answer plus the five corrections RetryNode allows, none of
    // them naming a field of the group, so the retries run out.
    for ($i = 0; $i < 6; $i++) {
      MockAiProvider::enqueue(new MockResponse(text: '{"nope": []}'));
    }
    MockAiProvider::enqueue(new MockResponse(text: 'The main fields could not be amended.'));

    $this->turn($session, 'Fix the title.');

    $results = $session->conversationToolResults();
    $this->assertSame('main_fields', $results[1]['result']['group']);
    $this->assertStringContainsString('does not match its schema', $results[1]['result']['error']);
    $this->assertSame(['Draft 1.0'], array_column($session->listDrafts(), 'name'), 'An incomplete amendment produces no usable draft.');

    // main_fields records its own error on the groups array, so the stored
    // record's own 'error' stays empty. The key still has to be there: the
    // frontend's draft record declares 'error' as always present.
    $stored = $session->getDraftRun('1.1');
    $this->assertArrayHasKey('error', $stored);
    $this->assertSame('', $stored['error']);
  }

  /**
   * Amending an unknown version fails cleanly and drafts nothing.
   */
  public function testAmendingUnknownVersionReportsFailureWithoutDrafting(): void {
    $session = $this->createSession($this->createUser());

    MockAiProvider::reset();
    MockAiProvider::enqueue($this->amendCall('call_1', '1.0'));
    MockAiProvider::enqueue(new MockResponse(text: 'Draft 1.0 does not exist in this session.'));

    $this->turn($session, 'Fix the title of draft 1.');

    $this->assertSame(
      ['error' => 'Draft 1.0 does not exist in this session.', 'amends' => '1.0', 'status' => 'failed'],
      $session->conversationToolResults()[0]['result'],
    );
    $this->assertSame([], $session->listDrafts());
  }

  /**
   * Removes a document the way the editor does, which archives it.
   */
  private function archive(AiEditorialSessionInterface $session, Media $media): void {
    $this->container->get(ContextDocumentRepository::class)->remove($session, (string) $media->id());
  }

  /**
   * Loads the session again, so it doesn't reuse documents it cached.
   */
  private function reloadSession(AiEditorialSessionInterface $session): ContentCreationSessionInterface {
    $fresh = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->loadUnchanged($session->id());
    $this->assertInstanceOf(ContentCreationSessionInterface::class, $fresh);

    return $fresh;
  }

  /**
   * Returns the IDs of the document descriptors, as strings.
   */
  private function documentIds(array $documents): array {
    return array_map('strval', array_column($documents, 'id'));
  }

  /**
   * Attaches a context document to the session.
   */
  private function attachDocument(AiEditorialSessionInterface $session, string $name): Media {
    file_put_contents('public://' . $name, 'contents');
    $file = File::create(['uri' => 'public://' . $name, 'filename' => $name, 'status' => 1]);
    $file->save();
    $media = Media::create([
      'bundle' => 'ai_context_document',
      'name' => $name,
      'status' => 1,
      'oe_ai_context_document' => ['target_id' => $file->id()],
      'oe_ai_session' => ['target_id' => $session->id()],
    ]);
    $media->save();

    return $media;
  }

  /**
   * Runs one turn of a session and returns the state it ended in.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session the turn belongs to.
   * @param string $message
   *   What the editor sent.
   *
   * @return \NeuronAI\Agent\AgentState
   *   The state of the finished run.
   */
  private function turn(AiEditorialSessionInterface $session, string $message): AgentState {
    return $this->container->get(NeuronAgentManagerInterface::class)
      ->createAgent('editorial', ['session' => $session])
      ->chat(new UserMessage($message), TRUE);
  }

  /**
   * The brief a queued drafting tool call sends when the test gives none.
   */
  private const BRIEF = 'Draft it, go ahead.';

  /**
   * The main_fields answer the seed draft of a news article is built from.
   */
  private const MAIN_FIELDS = '{"title": [{"value": "T"}], "field_teaser": [{"value": "S"}]}';

  /**
   * The seed draft's paragraphs answer, matching the text block schema.
   */
  private const PARAGRAPHS = '{"field_content_paragraphs": [{"field_text_body": [{"value": "<p>B</p>"}],'
    . ' "type": [{"target_id": "text_block"}]}]}';

  /**
   * The amendment's main_fields answer, distinct from the seed draft's.
   */
  private const AMENDED_MAIN_FIELDS = '{"title": [{"value": "T2"}], "field_teaser": [{"value": "S2"}]}';

  /**
   * The amendment's paragraphs answer, distinct from the seed draft's.
   */
  private const AMENDED_PARAGRAPHS = '{"field_content_paragraphs": [{"field_text_body": [{"value": "<p>B2</p>"}],'
    . ' "type": [{"target_id": "text_block"}]}]}';

  /**
   * Queues the responses of a turn that drafts both groups on first ask.
   *
   * @param string $answer
   *   What the editorial agent tells the editor about the draft it stored.
   */
  private function enqueueTurn(string $answer = 'Draft 1.0 is ready.'): void {
    MockAiProvider::enqueue($this->toolCall('call_1', self::BRIEF));
    MockAiProvider::enqueue(new MockResponse(text: self::MAIN_FIELDS));
    MockAiProvider::enqueue(new MockResponse(text: self::PARAGRAPHS));
    MockAiProvider::enqueue(new MockResponse(text: $answer));
  }

  /**
   * Queues the responses of a turn that amends a draft.
   *
   * @param string $version
   *   The version to amend.
   * @param array $groups
   *   The field group IDs to amend. Empty amends every group.
   * @param string $brief
   *   What the editor asked to change, in their own words. Empty omits the
   *   argument.
   * @param string $answer
   *   What the editorial agent tells the editor about the amendment.
   * @param string $callId
   *   The id the model gives the call.
   */
  private function enqueueAmend(string $version, array $groups = [], string $brief = '', string $answer = 'Draft 1.1 is ready.', string $callId = 'call_1'): void {
    MockAiProvider::enqueue($this->amendCall($callId, $version, $groups, $brief));
    if ($groups === [] || in_array('main_fields', $groups, TRUE)) {
      MockAiProvider::enqueue(new MockResponse(text: self::AMENDED_MAIN_FIELDS));
    }
    if ($groups === [] || in_array('field_content_paragraphs', $groups, TRUE)) {
      MockAiProvider::enqueue(new MockResponse(text: self::AMENDED_PARAGRAPHS));
    }
    MockAiProvider::enqueue(new MockResponse(text: $answer));
  }

  /**
   * The editorial agent's call of the drafting tool, with its brief.
   *
   * @param string $callId
   *   The id the model gives the call.
   * @param string $brief
   *   What the tool call says the editor asked for.
   */
  private function toolCall(string $callId, string $brief): MockResponse {
    return new MockResponse(
      toolCalls: [
        [
          'id' => $callId,
          'type' => 'function',
          'function' => [
            'name' => 'drafting_draft_content',
            'arguments' => json_encode(['brief' => $brief], JSON_THROW_ON_ERROR),
          ],
        ],
      ],
    );
  }

  /**
   * The editorial agent's call of the amend tool.
   *
   * @param string $callId
   *   The id the model gives the call.
   * @param string $version
   *   The version to amend.
   * @param array $groups
   *   The field group IDs to amend. Empty omits the argument, amending every
   *   group.
   * @param string $brief
   *   What the editor asked to change. Empty omits the argument.
   */
  private function amendCall(string $callId, string $version, array $groups = [], string $brief = ''): MockResponse {
    $arguments = ['version' => $version];
    if ($groups !== []) {
      $arguments['groups'] = $groups;
    }
    if ($brief !== '') {
      $arguments['brief'] = $brief;
    }

    return new MockResponse(
      toolCalls: [
        [
          'id' => $callId,
          'type' => 'function',
          'function' => [
            'name' => 'drafting_amend_draft',
            'arguments' => json_encode($arguments, JSON_THROW_ON_ERROR),
          ],
        ],
      ],
    );
  }

  /**
   * A reply that asks to amend one draft twice, under the call ids given.
   *
   * @param string $first
   *   The id of the first call.
   * @param string $second
   *   The id of the second call.
   * @param string $version
   *   The version both calls amend.
   */
  private function twoAmendCalls(string $first, string $second, string $version): MockResponse {
    $call = static fn (string $id): array => [
      'id' => $id,
      'type' => 'function',
      'function' => [
        'name' => 'drafting_amend_draft',
        'arguments' => json_encode(['version' => $version], JSON_THROW_ON_ERROR),
      ],
    ];

    return new MockResponse(toolCalls: [$call($first), $call($second)]);
  }

}
