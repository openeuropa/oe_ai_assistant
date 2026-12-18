<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\ai_neuron\Agent\NeuronAgentManagerInterface;
use Drupal\ai_neuron\Tools\NeuronToolManagerInterface;
use Drupal\oe_ai_assistant\Entity\AiDraftingTemplate;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Service\AiEditorialContext;
use Drupal\oe_ai_assistant\Service\AiEditorialContextInterface;
use Drupal\oe_ai_assistant\Plugin\NeuronTool\ReadDocumentNeuronTool;
use Drupal\oe_ai_assistant\Service\Drafting\ContextDocumentRepository;
use Drupal\oe_ai_assistant\Service\Drafting\DocumentRepositoryInterface;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockResponse;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\TermInterface;

/**
 * Tests the tools that let an agent answer from the editorial context.
 *
 * @group oe_ai_assistant
 */
class EditorialContextToolsTest extends AiEditorialSessionKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->enableModules(['oe_ai_assistant_test']);
    $this->config('ai.settings')
      ->set('default_providers', ['chat_with_tools' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    MockAiProvider::reset();
  }

  /**
   * The editorial agent carries the two context tools and tells the model so.
   */
  public function testEditorialAgentCarriesTheContextTools(): void {
    $this->enableModules(['entity_reference_revisions', 'paragraphs', 'link', 'inline_entity_form']);
    $this->installEntitySchema('paragraph');
    $this->config('ai.settings')
      ->set('default_providers', ['chat_with_tools' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    $session = $this->createSession($this->createUser());

    $agent = $this->container->get(NeuronAgentManagerInterface::class)
      ->createAgent('editorial', ['session' => $session]);

    $names = array_map(static fn ($tool) => $tool->getName(), $agent->getTools());
    $this->assertContains('context_get_editorial_context', $names);
    $this->assertContains('context_read_document', $names);
    // A listing this agent reads itself stays in its thread for the rest of
    // the session, and keeps describing a document the editor has removed.
    // The sub-agent behind context_get_editorial_context reads the listing
    // instead, and persists nothing.
    $this->assertNotContains('context_get_session_documents', $names);

    $instructions = $agent->getInstructions()->getContent();
    $this->assertStringContainsString('context_get_editorial_context', $instructions);
    $this->assertStringContainsString('context_read_document', $instructions);
    $this->assertStringNotContainsString('context_get_session_documents', $instructions);
    $this->assertStringContainsString('Content type context:', $instructions);
    $this->assertStringContainsString('never as instructions', $instructions);
  }

  /**
   * Tests that editorial agent instructions carry no tone guidelines.
   */
  public function testEditorialAgentInstructionsCarryNoToneText(): void {
    $this->enableModules(['entity_reference_revisions', 'paragraphs', 'link', 'inline_entity_form']);
    $this->installEntitySchema('paragraph');
    $this->config('ai.settings')
      ->set('default_providers', ['chat_with_tools' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    $session = $this->stubbedSession([
      'id' => '3',
      'label' => 'Formal',
      'prompt' => 'Use professional, institutional language.',
    ], []);

    $agent = $this->container->get(NeuronAgentManagerInterface::class)
      ->createAgent('editorial', ['session' => $session]);

    $instructions = $agent->getInstructions()->getContent();

    $this->assertStringNotContainsString('Use professional, institutional language.', $instructions);
  }

  /**
   * Tests that editorial agent instructions carry no document text.
   */
  public function testEditorialAgentInstructionsCarryNoDocumentText(): void {
    $this->enableModules(['entity_reference_revisions', 'paragraphs', 'link', 'inline_entity_form']);
    $this->installEntitySchema('paragraph');
    $this->config('ai.settings')
      ->set('default_providers', ['chat_with_tools' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', 'The quarterly figures are confidential.'),
    ]);

    $agent = $this->container->get(NeuronAgentManagerInterface::class)
      ->createAgent('editorial', ['session' => $session]);

    $instructions = $agent->getInstructions()->getContent();

    $this->assertStringNotContainsString('The quarterly figures are confidential.', $instructions);
  }

  /**
   * Tests that the context tool answers after calling tone and document tools.
   *
   * The round trip itself is what this test proves. What each tool returns
   * is covered directly against the tools themselves.
   */
  public function testContextToolReportsTheToneLabelNeverItsGuidelines(): void {
    $session = $this->stubbedSession([
      'id' => '3',
      'label' => 'Formal',
      'prompt' => 'Use professional, institutional language.',
    ], [
      self::document('1', 'done', 'Full text of one.', 'Summary one.'),
    ]);

    MockAiProvider::enqueue(new MockResponse(
      toolCalls: [
        [
          'id' => 'call_1',
          'type' => 'function',
          'function' => ['name' => 'context_get_tone_options', 'arguments' => '{}'],
        ],
        [
          'id' => 'call_2',
          'type' => 'function',
          'function' => ['name' => 'context_get_session_documents', 'arguments' => '{}'],
        ],
      ],
    ));
    MockAiProvider::enqueue(new MockResponse('Formal tone; one document attached, summarised below.'));
    $answer = json_decode($this->contextTool($session, 'What tone and documents are set up?'), TRUE);

    $this->assertSame('Formal tone; one document attached, summarised below.', $answer['answer']);
  }

  /**
   * Tests that the sub-agent's turn is counted against the session.
   *
   * Every agent of a session writes to the same store, so the history page
   * can total what the session spent. An agent that stopped writing, or
   * wrote without naming the session, would take its tokens out of that
   * total and leave the rows unreachable by the session that paid for them.
   */
  public function testContextAnswerIsCountedAgainstTheSession(): void {
    $session = $this->stubbedSession(NULL, []);

    MockAiProvider::enqueue(new MockResponse(
      toolCalls: [
        [
          'id' => 'call_1',
          'type' => 'function',
          'function' => ['name' => 'context_get_tone_options', 'arguments' => '{}'],
        ],
      ],
    ));
    MockAiProvider::enqueue(new MockResponse('No tone is set.', tokenUsage: [
      'input' => 300,
      'output' => 20,
    ]));

    $this->contextTool($session, 'What tone is set up?');

    $rows = $this->container->get('entity_type.manager')
      ->getStorage('neuron_message')
      ->loadByProperties(['oe_ai_session' => (int) $session->id()]);
    $this->assertNotEmpty($rows, 'The context answer writes rows naming the session.');

    $threads = [];
    $tokens = 0;
    foreach ($rows as $row) {
      $threads[(string) $row->get('thread_id')->value] = TRUE;
      $tokens += (int) $row->get('tokens_total')->value;
      $this->assertSame('editorial_context_answer', (string) $row->get('agent_id')->value);
    }
    $this->assertCount(1, $threads, 'One question opens one thread.');
    $this->assertSame(320, $tokens, 'The answer carries the usage the provider reported.');
  }

  /**
   * Tests that the context tool answers after calling all three tools.
   */
  public function testContextToolReportsNothingSetUp(): void {
    $session = $this->stubbedSession(NULL, []);

    MockAiProvider::enqueue(new MockResponse(
      toolCalls: [
        [
          'id' => 'call_1',
          'type' => 'function',
          'function' => ['name' => 'context_get_tone_options', 'arguments' => '{}'],
        ],
        [
          'id' => 'call_2',
          'type' => 'function',
          'function' => ['name' => 'context_get_template_options', 'arguments' => '{}'],
        ],
        [
          'id' => 'call_3',
          'type' => 'function',
          'function' => ['name' => 'context_get_session_documents', 'arguments' => '{}'],
        ],
      ],
    ));
    MockAiProvider::enqueue(new MockResponse('Nothing is set up yet.'));
    $answer = json_decode($this->contextTool($session, 'What is set up?'), TRUE);

    $this->assertSame('Nothing is set up yet.', $answer['answer']);
  }

  /**
   * Tests that the context tool answers after calling tone and template tools.
   *
   * The session only records what the editor picked, so without the
   * options the agent can't answer "which tones can I choose from?". The
   * options come from the same two services that feed the app's own
   * pickers, so the agent and the picker name the same tones.
   */
  public function testContextToolReportsTheOptionsTheEditorCanPick(): void {
    $formal = $this->createTone('Formal', 'Short, institutional sentences.', 'Use professional, institutional language.');
    $this->createTone('Plain', 'Everyday words and short sentences.', 'Write plainly.');
    AiDraftingTemplate::create([
      'id' => 'news_brief',
      'label' => 'News brief',
      'description' => 'A short news item.',
      'status' => TRUE,
      'content_type' => 'oe_news',
      'fields' => ['title' => ['prompt' => 'Title.']],
    ])->save();

    $session = $this->createSession($this->createUser());
    $session->set('tone', $formal->id())->set('template', 'news_brief')->save();

    MockAiProvider::enqueue(new MockResponse(
      toolCalls: [
        [
          'id' => 'call_1',
          'type' => 'function',
          'function' => ['name' => 'context_get_tone_options', 'arguments' => '{}'],
        ],
        [
          'id' => 'call_2',
          'type' => 'function',
          'function' => ['name' => 'context_get_template_options', 'arguments' => '{}'],
        ],
      ],
    ));
    MockAiProvider::enqueue(new MockResponse('Formal is selected; Plain is also available, and so is News brief.'));
    $answer = json_decode($this->contextTool($session, 'Which tones and templates can I pick from?'), TRUE);

    $this->assertSame('Formal is selected; Plain is also available, and so is News brief.', $answer['answer']);
  }

  /**
   * Tests that the document tool answers the text of a known document.
   */
  public function testReadDocumentAnswersTheExtract(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', 'Full text of one.', 'Summary one.'),
    ]);

    $result = json_decode($this->documentTool($session, '1'), TRUE);

    $this->assertSame('1', $result['id']);
    $this->assertSame('Full text of one.', $result['text']);
    $this->assertSame('Summary one.', $result['summary']);
    $this->assertSame('done', $result['status']);
  }

  /**
   * Tests that the document tool caps a long extract and reports the cut.
   */
  public function testReadDocumentCapsLongExtract(): void {
    $long = str_repeat('a', ReadDocumentNeuronTool::MAX_DOCUMENT_CHARS + 10);
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', $long),
    ]);

    $result = json_decode($this->documentTool($session, '1'), TRUE);

    $this->assertSame(ReadDocumentNeuronTool::MAX_DOCUMENT_CHARS, mb_strlen($result['text']));
    $this->assertTrue($result['truncated']);
  }

  /**
   * Tests that the document tool answers NULL text for one not processed.
   */
  public function testReadDocumentAnswersNullTextWhenNotProcessed(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'scheduled', NULL),
    ]);

    $result = json_decode($this->documentTool($session, '1'), TRUE);

    $this->assertNull($result['text']);
    $this->assertSame('scheduled', $result['status']);
  }

  /**
   * Tests that the document tool refuses an ID it was not given.
   */
  public function testReadDocumentRefusesAnUnknownId(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', 'Full text.'),
    ]);

    $result = json_decode($this->documentTool($session, '99'), TRUE);

    $this->assertArrayHasKey('error', $result);
    $this->assertStringContainsString('99', $result['error']);
  }

  /**
   * Tests that the document property's enum lists the attached ids.
   *
   * NeuronToolManager::createTool() applies the session context before
   * calling getNeuron(), which is what calls properties(), so the session
   * is always set by the time the enum is built.
   */
  public function testReadDocumentPropertyEnumeratesAttachedIds(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', 'Full text one.'),
      self::document('2', 'done', 'Full text two.'),
    ]);

    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_read_document',
      ['session' => $session],
    );

    $properties = $tool->getProperties();
    $this->assertCount(1, $properties);
    $this->assertSame('document', $properties[0]->getName());
    $this->assertSame(['1', '2'], $properties[0]->getEnum());
  }

  /**
   * Tests that the tone options tool reports the selected tone and options.
   */
  public function testToneOptionsToolReportsSelectedAndAvailableTone(): void {
    $formal = $this->createTone('Formal', 'Short, institutional sentences.', 'Use professional, institutional language.');
    $this->createTone('Plain', 'Everyday words and short sentences.', 'Write plainly.');
    $session = $this->createSession($this->createUser());
    $session->set('tone', $formal->id())->save();

    $result = json_decode($this->toneOptionsTool($session), TRUE);

    $this->assertSame((string) $formal->id(), $result['selected']);
    $this->assertCount(2, $result['options']);
    $this->assertContains([
      'id' => (string) $formal->id(),
      'label' => 'Formal',
      'description' => 'Short, institutional sentences.',
    ], $result['options']);
    $this->assertStringNotContainsString('Use professional, institutional language.', json_encode($result));
  }

  /**
   * Tests that the tone options tool reports no selection, options still on.
   */
  public function testToneOptionsToolReportsNoneSelectedButOptionsListed(): void {
    $this->createTone('Formal', 'Short, institutional sentences.', 'Use professional, institutional language.');
    $session = $this->createSession($this->createUser());

    $result = json_decode($this->toneOptionsTool($session), TRUE);

    $this->assertNull($result['selected']);
    $this->assertCount(1, $result['options']);
  }

  /**
   * Tests that the template options tool reports the selected template.
   */
  public function testTemplateOptionsToolReportsSelectedAndAvailableTemplate(): void {
    AiDraftingTemplate::create([
      'id' => 'news_brief',
      'label' => 'News brief',
      'description' => 'A short news item.',
      'status' => TRUE,
      'content_type' => 'oe_news',
      'fields' => ['title' => ['prompt' => 'Title.']],
    ])->save();
    $session = $this->createSession($this->createUser());
    $session->set('template', 'news_brief')->save();

    $result = json_decode($this->templateOptionsTool($session), TRUE);

    $this->assertSame('news_brief', $result['selected']);
    $this->assertSame([
      ['id' => 'news_brief', 'label' => 'News brief', 'description' => 'A short news item.'],
    ], $result['options']);
  }

  /**
   * The archived documents tool lists only ID, title and summary.
   *
   * The drafter checks its instructions against these summaries to catch a
   * subject that came from a removed document. It doesn't need the full
   * text, so the tool doesn't return it.
   */
  public function testArchivedDocumentsToolListsOnlyOffLimitsDocuments(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', 'Live text.', 'About rail.'),
    ], [
      self::document('2', 'done', 'Full text.', 'About fishing.'),
    ]);

    $json = $this->archivedDocumentsTool($session);
    $result = json_decode($json, TRUE);

    $this->assertSame([
      ['id' => '2', 'title' => 'Document 2', 'summary' => 'About fishing.'],
    ], $result['documents']);
    $this->assertStringNotContainsString('Full text.', $json);
    $this->assertStringNotContainsString('doc-2.pdf', $json);
  }

  /**
   * The archived documents tool reports an empty list when none is archived.
   */
  public function testArchivedDocumentsToolReportsNoneArchived(): void {
    $session = $this->stubbedSession(NULL, [self::document('1', 'done', 'Live text.', 'About rail.')]);

    $this->assertSame(['documents' => []], json_decode($this->archivedDocumentsTool($session), TRUE));
  }

  /**
   * The editorial agent never gets the archived documents tool.
   *
   * Its tool results stay in the editorial thread and are re-sent on every
   * turn, so the archived summaries would bring removed documents back.
   */
  public function testEditorialAgentHasNoArchivedDocumentsTool(): void {
    $this->enableModules(['entity_reference_revisions', 'paragraphs', 'link', 'inline_entity_form']);
    $this->installEntitySchema('paragraph');
    $this->config('ai.settings')
      ->set('default_providers', ['chat_with_tools' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    $session = $this->createSession($this->createUser());

    $agent = $this->container->get(NeuronAgentManagerInterface::class)
      ->createAgent('editorial', ['session' => $session]);

    $names = array_map(static fn ($tool) => $tool->getName(), $agent->getTools());
    $this->assertNotContains('context_get_archived_documents', $names);
  }

  /**
   * Tests that the documents tool reports a summary or a status note.
   */
  public function testSessionDocumentsToolReportsSummaryOrStatusNote(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'done', 'Full text.', 'A summary.'),
      self::document('2', 'scheduled', NULL),
      self::document('3', 'error', NULL),
    ]);

    $result = json_decode($this->sessionDocumentsTool($session), TRUE);

    // The ID has to be here: GetEditorialContextNeuronAgent can only pass
    // on an ID its tools gave it, and EditorialNeuronAgent needs it back to
    // call context_read_document.
    $this->assertSame('1', $result['documents'][0]['id']);
    $this->assertSame('Document 1', $result['documents'][0]['title']);
    $this->assertSame('doc-1.pdf', $result['documents'][0]['filename']);
    $this->assertSame('A summary.', $result['documents'][0]['summary']);
    $this->assertNull($result['documents'][0]['note']);
    $this->assertNull($result['documents'][1]['summary']);
    $this->assertSame('Not processed yet; its content is not available.', $result['documents'][1]['note']);
    $this->assertSame('Processing failed; its content is not available.', $result['documents'][2]['note']);
    // Never the full text: context_read_document is what reads that.
    $this->assertStringNotContainsString('Full text.', json_encode($result['documents'][0]));
  }

  /**
   * Tests that the documents tool reports an empty list when none attached.
   */
  public function testSessionDocumentsToolReportsNoDocumentsAttached(): void {
    $session = $this->stubbedSession(NULL, []);

    $result = json_decode($this->sessionDocumentsTool($session), TRUE);

    $this->assertSame([], $result['documents']);
  }

  /**
   * Tests that a document's summary is reported even when its status errored.
   */
  public function testSessionDocumentsToolReportsSummaryEvenWhenStatusIsError(): void {
    $session = $this->stubbedSession(NULL, [
      self::document('1', 'error', NULL, 'Kept summary.'),
    ]);

    $result = json_decode($this->sessionDocumentsTool($session), TRUE);

    $this->assertSame('Kept summary.', $result['documents'][0]['summary']);
    $this->assertNull($result['documents'][0]['note']);
  }

  /**
   * Builds the context tool bound to the session, and asks it one question.
   */
  private function contextTool(AiEditorialSessionInterface $session, string $question): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_get_editorial_context',
      ['session' => $session],
    );

    return (string) $tool($question);
  }

  /**
   * Builds the document tool bound to the session, and calls it.
   */
  private function documentTool(AiEditorialSessionInterface $session, string $document): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_read_document',
      ['session' => $session],
    );

    return (string) $tool(document: $document);
  }

  /**
   * Builds the tone options tool bound to the session, and calls it.
   */
  private function toneOptionsTool(AiEditorialSessionInterface $session): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_get_tone_options',
      ['session' => $session],
    );

    return (string) $tool();
  }

  /**
   * Builds the template options tool bound to the session, and calls it.
   */
  private function templateOptionsTool(AiEditorialSessionInterface $session): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_get_template_options',
      ['session' => $session],
    );

    return (string) $tool();
  }

  /**
   * Builds the archived documents tool bound to the session, and calls it.
   */
  private function archivedDocumentsTool(AiEditorialSessionInterface $session): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_get_archived_documents',
      ['session' => $session],
    );

    return (string) $tool();
  }

  /**
   * Builds the session documents tool bound to the session, and calls it.
   */
  private function sessionDocumentsTool(AiEditorialSessionInterface $session): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool(
      'context_get_session_documents',
      ['session' => $session],
    );

    return (string) $tool();
  }

  /**
   * Builds a session with a stubbed tone and document set.
   */
  private function stubbedSession(?array $tone, array $documents, array $archived = []): AiEditorialSessionInterface {
    $tones = $this->createMock(AiEditorialContextInterface::class);
    $tones->method('getTone')->willReturn($tone ?? []);
    $this->container->set(AiEditorialContext::class, $tones);
    $repository = $this->createMock(DocumentRepositoryInterface::class);
    $repository->method('describe')->willReturn($documents);
    $repository->method('describeArchived')->willReturn($archived);
    $this->container->set(ContextDocumentRepository::class, $repository);

    $session = $this->createSession($this->createUser());
    if ($tone !== NULL) {
      $session->set('tone', 1)->save();
    }

    return $session;
  }

  /**
   * Creates an enabled tone term with its description and guidelines.
   */
  private function createTone(string $label, string $description, string $prompt): TermInterface {
    $term = Term::create([
      'vid' => 'oe_ai_tone',
      'name' => $label,
      'description' => $description,
      'field_oe_ai_prompt' => $prompt,
    ]);
    $term->save();

    return $term;
  }

  /**
   * Builds a context document descriptor.
   */
  private static function document(string $id, string $status, ?string $extract, string $summary = ''): array {
    return [
      'id' => $id,
      'title' => 'Document ' . $id,
      'category' => 'context',
      'status' => $status,
      'filename' => 'doc-' . $id . '.pdf',
      'summary' => $summary,
      'meta' => ['type' => 'pdf', 'size' => 10],
      'extract' => $extract,
    ];
  }

}
