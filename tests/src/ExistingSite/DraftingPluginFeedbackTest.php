<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\ExistingSite;

use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\Core\Url;
use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant\Neuron\Chat\History\EditorialMessageStore;
use Drupal\oe_ai_assistant\Plugin\NeuronTool\SaveDraftNeuronTool;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Utils;
use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\Chat\Messages\ToolResultMessage;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Tools\ToolCall;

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
   * The site stores one feedback when the editor's ratings overlap.
   */
  public function testParallelSavesStoreOneFeedback(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);

    // The test browser sends one request at a time, so the saves would
    // never overlap. A second HTTP client sends them together, with the
    // session cookie and the CSRF token of the browser so the site sees
    // the same user.
    $cookies = [];
    foreach ($this->getSession()->getDriver()->getClient()->getCookieJar()->all() as $cookie) {
      $cookies[] = $cookie->getName() . '=' . $cookie->getValue();
    }
    $headers = [
      'Content-Type' => 'application/json',
      'X-CSRF-Token' => $this->getCsrfToken(),
      'Cookie' => implode('; ', $cookies),
    ];
    $client = new Client(['base_uri' => $this->baseUrl, 'http_errors' => FALSE]);

    // Overlapping saves do not collide on every try, so one round alone
    // could pass. Each of the 5 rounds rates a new reply with 6 requests
    // at once, and alternates up and down like an editor clicking fast.
    $report = [];
    $statuses = [];
    $counts = [];
    $replies = [];
    foreach (range(1, 5) as $round) {
      $reply = $this->createReply($session, sprintf('Reply %d.', $round));
      $replies[] = $reply;

      $promises = [];
      foreach (range(1, 6) as $i) {
        $promises[] = $client->postAsync('/api/ai/plugins/drafting/save-feedback', [
          'headers' => $headers,
          'body' => json_encode([
            'sessionId' => $session->id(),
            'messageId' => $reply->get('message_id')->value,
            'type' => 'message',
            'rating' => $i % 2 ? 'up' : 'down',
          ]),
        ]);
      }

      $statuses[$round] = array_map(
        static fn (array $r): int => $r['value']->getStatusCode(),
        Utils::settle($promises)->wait(),
      );

      $counts[$round] = count($this->feedbackOn($session, $reply, (int) $user->id()));
      $report[] = sprintf('round %d: statuses %s, stored %d', $round, implode(',', $statuses[$round]), $counts[$round]);
    }

    // If the retry does not work, some saves can return status 500.
    // Verify that all the saves return 200.
    $this->assertSame(array_fill(1, 5, array_fill(0, 6, 200)), $statuses, 'Each save must answer 200. ' . implode('; ', $report));
    $this->assertSame(array_fill(1, 5, 1), $counts, 'One user must hold one feedback per reply. ' . implode('; ', $report));

    $items = array_values(array_filter($this->getMessages($session), static fn (array $m): bool => $m['id'] === $replies[0]->get('message_id')->value));
    $own = array_filter($items[0]['feedback'] ?? [], static fn (array $f): bool => $f['own']);
    $this->assertCount(1, $own, 'get-messages must return one own feedback on the reply.');

    // One delete leaves the reply with no feedback only if the 6 saves
    // stored a single entry.
    $deleted = $this->httpPost('/api/ai/plugins/drafting/delete-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $replies[0]->get('message_id')->value,
      'type' => 'message',
    ]);
    $this->assertSame(['deleted' => TRUE], json_decode($deleted['body'], TRUE));
    $this->assertEmpty($this->feedbackOn($session, $replies[0], (int) $user->id()), 'No feedback must stay after deleted:TRUE.');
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
   * Tests that a draft evaluation with a remark of only spaces is refused.
   */
  public function testEvaluationWithBlankRemarkIsRefused(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);
    $this->createSaveResult($session, '1.0');

    // The request schema accepts this body, because minLength counts the
    // spaces. The server removes the spaces, and the evaluation then has
    // no value.
    $result = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'remark' => '   ',
    ]);
    $this->assertSame(400, $result['status'], 'Body: ' . $result['body']);
    $this->assertEmpty($this->feedbackOf($session), 'No evaluation is stored.');
  }

  /**
   * The request schema refuses a mixed body and one with no feedback in it.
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

    // Use a saved draft, because a reply refuses all draft evaluations.
    // The plugin also refuses an empty evaluation with status 400.
    // The code "bad_request" shows that the schema refused it.
    $this->createSaveResult($session, '1.0');

    // The draft branch requires a quality, an issue or a remark.
    $nothing = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
    ]);
    $this->assertSame(400, $nothing['status']);
    $this->assertSame('bad_request', json_decode($nothing['body'], TRUE)['code']);

    // An empty remark passes the rule above. The minLength rule refuses it.
    $noText = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'remark' => '',
    ]);
    $this->assertSame(400, $noText['status'], 'An evaluation of an empty remark alone is refused.');
    $this->assertSame('bad_request', json_decode($noText['body'], TRUE)['code']);

    $tooLongEvaluation = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'remark' => str_repeat('a', 501),
    ]);
    $this->assertSame(400, $tooLongEvaluation['status'], 'An evaluation with a remark of 501 characters is refused.');
    $this->assertSame('bad_request', json_decode($tooLongEvaluation['body'], TRUE)['code']);

    $this->assertEmpty($this->feedbackOf($session), 'No evaluation is stored.');

    $atLimitEvaluation = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'toolCallId' => self::SAVE_CALL_ID,
      'type' => 'draft',
      'remark' => str_repeat('a', 500),
    ]);
    $this->assertSame(200, $atLimitEvaluation['status'], 'An evaluation with a remark of 500 characters is stored.');

    // The remark field itself has no length limit, so the maxLength of
    // the request contract is the only cap. These two bodies pin it at
    // 500 characters.
    $atLimit = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
      'remark' => str_repeat('a', 500),
    ]);
    $this->assertSame(200, $atLimit['status'], 'A remark of 500 characters is stored.');

    $tooLong = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
      'remark' => str_repeat('a', 501),
    ]);
    $this->assertSame(400, $tooLong['status'], 'A longer remark is refused.');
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
   * The editor rates the words the model writes beside a tool call.
   */
  public function testTextBeforeToolCallTakesRating(): void {
    $user = $this->createUser(['use oe ai assistant']);
    $this->loginUser($user);
    $session = $this->createSession($user);

    // Write the 4 rows of one chat turn through the store the agent uses.
    // The rows then carry the roles and the meta types of a drafting run:
    // 1. The prompt of the user.
    // 2. An answer with text and a tool call in the same row, as
    //    \Drupal\ai_neuron\Providers\DrupalAiProvider::toMessage() builds it.
    // 3. The result of the tool call, which settles it.
    // 4. The last reply of the model.
    $store = \Drupal::service(EditorialMessageStore::class)->forSession($session);
    $thread = $session->editorialThread();
    $store->append($thread, new UserMessage('Please draft it, go ahead.'));
    $call = new ToolCall('drafting_draft_content', 'call_1', []);
    $store->append($thread, new ToolCallMessage('Sure, drafting now.', [$call]));
    $settled = new ToolCall('drafting_draft_content', 'call_1', []);
    $settled->setResult(json_encode(['version' => '1.0']));
    $store->append($thread, new ToolResultMessage([$settled]));
    $store->append($thread, new AssistantMessage('Draft 1.0 is ready.'));

    // The transcript shows the text of the tool call row as an assistant
    // reply. It has an id of its own, so the client shows it like any other
    // reply.
    $messages = $this->getMessages($session);
    $intro = array_values(array_filter($messages, static fn (array $m): bool => ($m['content'] ?? NULL) === 'Sure, drafting now.'));
    $this->assertCount(1, $intro, 'The transcript shows the text of the tool call row. ' . json_encode($messages));
    $this->assertSame('assistant', $intro[0]['role']);
    $this->assertNotEmpty($intro[0]['id']);

    $rated = $this->httpPost('/api/ai/plugins/drafting/save-feedback', [
      'sessionId' => $session->id(),
      'messageId' => $intro[0]['id'],
      'type' => 'message',
      'rating' => 'up',
    ]);
    $this->assertSame(200, $rated['status'], 'The reply must take a rating. Body: ' . $rated['body']);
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
   * The feedback page opens only under the session that holds the feedback.
   */
  public function testFeedbackPageOpensOnlyUnderItsSession(): void {
    // The name holds a character that HTML escapes. The title of the page
    // has to show the apostrophe and not its code.
    $user = $this->createUser(['use oe ai assistant'], "D'Amico_" . $this->randomMachineName(4));
    $this->loginUser($user);
    $session = $this->createSession($user);
    $reply = $this->createReply($session, 'The draft is ready.');
    $this->saveFeedback([
      'sessionId' => $session->id(),
      'messageId' => $reply->get('message_id')->value,
      'type' => 'message',
      'rating' => 'up',
    ]);
    $entries = $this->feedbackOf($session);
    $feedback = reset($entries);

    $this->drupalGet($feedback->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextContains('css', 'h1', 'Message by ' . $user->getDisplayName());

    // The user can view this second session too. Nothing but the mismatch
    // of the two ids keeps the page shut here.
    $other = $this->createSession($user);
    $this->drupalGet($this->feedbackPageUrl($other, $feedback));
    $this->assertSession()->statusCodeEquals(404);

    // A session of another user, which this user cannot read. The route
    // checks access on the feedback alone, so the mismatch is what shuts
    // the page, and the answer is a 404 rather than a 403.
    $foreign = $this->createSession($this->createUser(['use oe ai assistant']));
    $this->drupalGet($this->feedbackPageUrl($foreign, $feedback));
    $this->assertSession()->statusCodeEquals(404);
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

    // An administrator reaches every feedback in the session.
    // The chat shows them every entry and the feedback page opens for them.
    $admin = $this->createUser(['use oe ai assistant', 'administer ai editorial sessions']);
    $this->loginUser($admin);
    $messages = $this->getMessages($session);
    $this->assertCount(2, $messages[0]['feedback'], 'The chat shows an administrator every entry.');
    $this->assertSame([FALSE, FALSE], array_column($messages[0]['feedback'], 'own'));
    $this->drupalGet($session->toUrl('feedback'));
    $this->assertSession()->statusCodeEquals(200);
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
   * Builds the feedback page URL that pairs a feedback with a session.
   */
  protected function feedbackPageUrl(AiEditorialSessionInterface $session, AiEditorialFeedbackInterface $feedback): Url {
    return Url::fromRoute('entity.ai_editorial_feedback.canonical', [
      'ai_editorial_session' => $session->id(),
      'ai_editorial_feedback' => $feedback->id(),
    ]);
  }

  /**
   * Loads the feedback one user stored on one row of a session.
   */
  protected function feedbackOn(AiEditorialSessionInterface $session, NeuronMessageInterface $row, int $uid): array {
    return array_filter(
      $this->feedbackOf($session),
      static fn ($entry): bool => (int) $entry->get('message')->target_id === (int) $row->id()
        && (int) $entry->getOwnerId() === $uid,
    );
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
