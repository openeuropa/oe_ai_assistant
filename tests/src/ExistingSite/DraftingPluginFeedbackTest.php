<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\ExistingSite;

use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Plugin\NeuronTool\SaveDraftNeuronTool;

/**
 * Integration test for the feedback actions of the drafting plugin.
 *
 * The editor rates a reply and evaluates a saved draft over HTTP, then
 * reads both back from the transcript. The tests pin which bodies the
 * request schema accepts, which rows take which kind of feedback, and
 * whose feedback a reader gets back.
 */
class DraftingPluginFeedbackTest extends DraftingPluginTestBase {

  /**
   * The call the fixture's save answered, which addresses its evaluation.
   */
  private const SAVE_CALL_ID = 'call_save_1';

  /**
   * The editor rates a reply, edits the rating, then removes it.
   */
  public function testRatingLifecycle(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);
    $reply = $this->createReply($session, 'The draft is ready.');

    $saved = $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
    ]);
    $this->assertSame('up', $saved['rating']);
    $this->assertTrue($saved['own']);
    $this->assertSame($user->getAccountName(), $saved['userName']);
    $this->assertArrayNotHasKey('remark', $saved);

    // A second save on the same row updates the feedback this user already
    // gave, so the id stays the same and only the values change.
    $edited = $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'down',
      'remark' => 'The dates are wrong.',
    ]);
    $this->assertSame($saved['id'], $edited['id']);
    $this->assertSame('down', $edited['rating']);
    $this->assertSame('The dates are wrong.', $edited['remark']);
    $this->assertCount(1, $this->feedbackOf($session));

    $first = $this->httpPost('/api/ai/plugins/drafting/delete-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
    ]);
    $this->assertSame(['deleted' => TRUE], json_decode($first['body'], TRUE));

    // The second delete has nothing left to remove, and says so instead of
    // failing the request.
    $second = $this->httpPost('/api/ai/plugins/drafting/delete-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
    ]);
    $this->assertSame(['deleted' => FALSE], json_decode($second['body'], TRUE));
    $this->assertCount(0, $this->feedbackOf($session));
  }

  /**
   * The editor evaluates a draft the save tool stored.
   */
  public function testDraftEvaluation(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);
    $this->createSaveResult($session, '2.1');

    $saved = $this->saveFeedback([
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'quality' => 4,
      'issues' => ['accuracy', 'layout'],
      'remark' => 'The milestones repeat themselves.',
    ]);

    $this->assertSame('draft', $saved['type']);
    $this->assertSame(4, $saved['quality']);
    $this->assertSame(['accuracy', 'layout'], $saved['issues']);
    $this->assertSame('The milestones repeat themselves.', $saved['remark']);

    // The endpoint takes an evaluation with a quality and nothing else,
    // and this save clears the issues the first one listed.
    $praised = $this->saveFeedback([
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'quality' => 5,
    ]);
    $this->assertSame(5, $praised['quality']);
    $this->assertArrayNotHasKey('issues', $praised);
  }

  /**
   * The request schema refuses a mixed body and an incomplete evaluation.
   */
  public function testSchemaRefusesMixedBodies(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);
    $reply = $this->createReply($session, 'The draft is ready.');

    // The message branch refuses a field of the other kind.
    $mixed = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
      'quality' => 3,
    ]);
    $this->assertSame(400, $mixed['status']);

    // The message branch requires a rating.
    $empty = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
    ]);
    $this->assertSame(400, $empty['status']);

    // The draft branch refuses a body with no quality, with or without
    // issues.
    $nothing = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => 'call_save_1',
      'type' => 'draft',
    ]);
    $this->assertSame(400, $nothing['status']);

    $noQuality = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => 'call_save_1',
      'type' => 'draft',
      'issues' => ['accuracy'],
    ]);
    $this->assertSame(400, $noQuality['status']);
  }

  /**
   * Each feedback takes its own kind of row, and an unknown row is a 404.
   */
  public function testTargetRules(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);
    $this->createReply($session, 'The draft is ready.');
    $save = $this->createSaveResult($session, '2.1');

    $ratingOnSave = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $save->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
    ]);
    $this->assertSame(400, $ratingOnSave['status']);

    $evaluationOnNoCall = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => 'call_nothing_saved_this',
      'type' => 'draft',
      'quality' => 3,
      'issues' => ['accuracy'],
    ]);
    $this->assertSame(404, $evaluationOnNoCall['status']);

    $unknown = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => 'ffffffff-ffff-4fff-8fff-ffffffffffff',
      'type' => 'message',
      'rating' => 'up',
    ]);
    $this->assertSame(404, $unknown['status']);
  }

  /**
   * A reply that also calls a tool takes a rating on the words it carries.
   */
  public function testRatingOnTheReplyThatCallsTheSaveTool(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);

    // Neuron stores a reply that also calls a tool as one row, with the
    // words in the content and the call in the meta.
    $reply = $this->createRow($session, 'assistant', [
      'content' => json_encode([['type' => 'text', 'content' => 'I am saving it now.']], JSON_THROW_ON_ERROR),
      'meta' => json_encode([
        'type' => 'tool_call',
        'tools' => [
          ['name' => SaveDraftNeuronTool::TOOL_ID, 'callId' => 'call_save_9'],
        ],
      ], JSON_THROW_ON_ERROR),
    ]);

    $saved = $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
    ]);
    $this->assertSame('up', $saved['rating']);
  }

  /**
   * A step that saved two drafts takes an evaluation of each of them.
   */
  public function testEvaluationsOfTwoSavesInOneRow(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);
    $this->createSaveResult($session, '2.1', [self::SAVE_CALL_ID, 'call_save_2']);

    $first = $this->saveFeedback([
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'quality' => 4,
      'issues' => ['layout'],
    ]);
    $second = $this->saveFeedback([
      'sessionId' => $session->id(),
      'toolCallId' => 'call_save_2',
      'type' => 'draft',
      'quality' => 2,
      'issues' => ['accuracy'],
    ]);

    $this->assertSame(self::SAVE_CALL_ID, $first['toolCallId']);
    $this->assertSame('call_save_2', $second['toolCallId']);
    $this->assertNotSame($first['id'], $second['id']);
    $this->assertCount(2, $this->feedbackOf($session));
  }

  /**
   * The transcript carries the row id and the feedback of each message.
   */
  public function testGetMessagesCarriesFeedback(): void {
    $owner = $this->createUser(['use oe ai assistant']);
    $this->loginUser($owner);
    $session = $this->createSession($owner);
    $reply = $this->createReply($session, 'The draft is ready.');

    $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
      'remark' => 'Exactly what I asked for.',
    ]);

    $messages = $this->getMessages($session);
    $this->assertCount(1, $messages);
    $this->assertSame($reply->get('message_id')->value, $messages[0]['id']);
    $this->assertCount(1, $messages[0]['feedback']);
    $this->assertSame('up', $messages[0]['feedback'][0]['rating']);
    $this->assertTrue($messages[0]['feedback'][0]['own']);
  }

  /**
   * An auditor reads everyone's feedback in a session, the owner only theirs.
   */
  public function testWhoReadsWhoseFeedback(): void {
    $owner = $this->createUser(['use oe ai assistant']);
    $auditor = $this->createUser(['use oe ai assistant', 'audit ai editorial session']);
    $other = $this->createUser(['use oe ai assistant']);

    $this->loginUser($owner);
    $session = $this->createSession($owner);
    $reply = $this->createReply($session, 'The draft is ready.');
    $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
    ]);

    // The auditor reaches the session of another editor, and reads the
    // feedback of everyone in it.
    $this->loginUser($auditor);
    $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'down',
    ]);
    $messages = $this->getMessages($session);
    $this->assertCount(2, $messages[0]['feedback']);
    $own = array_column($messages[0]['feedback'], 'own');
    $this->assertSame([FALSE, TRUE], $own, 'The auditor owns the second feedback alone.');

    // An editor without the permission reaches no session but their own.
    $this->loginUser($other);
    $refused = $this->httpPost('/api/ai/plugins/drafting/get-messages', [
      'sessionId' => $session->id(),
    ]);
    $this->assertSame(403, $refused['status']);

    // The owner reads their own feedback and not the auditor's.
    $this->loginUser($owner);
    $messages = $this->getMessages($session);
    $this->assertCount(1, $messages[0]['feedback']);
    $this->assertSame('up', $messages[0]['feedback'][0]['rating']);
  }

  /**
   * Posts a body to save-feedback and returns the stored feedback.
   */
  protected function saveFeedback(array $body): array {
    $result = $this->httpPost('/api/ai/plugins/drafting/save-feedback', $body);
    $this->assertSame(200, $result['status'],
      'save-feedback should return 200. Body: ' . substr($result['body'], 0, 500));

    return json_decode($result['body'], TRUE);
  }

  /**
   * Loads the feedback stored for a session.
   */
  protected function feedbackOf(AiEditorialSessionInterface $session): array {
    $storage = \Drupal::entityTypeManager()->getStorage('ai_editorial_feedback');
    // The endpoints write in the web process, and this process keeps the
    // entities it loaded before that write in its static cache.
    $storage->resetCache();

    return $storage->loadByProperties(['session' => $session->id()]);
  }

  /**
   * Writes an assistant reply into the editorial thread of a session.
   */
  protected function createReply(AiEditorialSessionInterface $session, string $text): NeuronMessageInterface {
    return $this->createRow($session, 'assistant', [
      'content' => json_encode([['type' => 'text', 'content' => $text]], JSON_THROW_ON_ERROR),
    ]);
  }

  /**
   * Writes the tool result row that saving a draft leaves in the thread.
   */
  protected function createSaveResult(AiEditorialSessionInterface $session, string $version, array $callIds = [self::SAVE_CALL_ID]): NeuronMessageInterface {
    $tools = array_map(static fn (string $callId): array => [
      'name' => SaveDraftNeuronTool::TOOL_ID,
      'callId' => $callId,
      'result' => json_encode(['version' => $version, 'nodeId' => '1'], JSON_THROW_ON_ERROR),
    ], $callIds);

    return $this->createRow($session, 'user', [
      'meta' => json_encode([
        'type' => 'tool_call_result',
        'tools' => $tools,
      ], JSON_THROW_ON_ERROR),
    ]);
  }

  /**
   * Writes one row into the editorial thread of a session.
   */
  private function createRow(AiEditorialSessionInterface $session, string $role, array $values): NeuronMessageInterface {
    return $this->seedNeuronRow($session, $session->editorialThread(), ['role' => $role] + $values);
  }

}
