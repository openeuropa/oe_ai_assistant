<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant_content_review\Kernel;

use Drupal\ai_content_review\Entity\ReviewRecordInterface;
use Drupal\ai_content_review\Entity\ReviewRule;
use Drupal\ai_neuron\Agent\NeuronAgentManagerInterface;
use Drupal\ai_neuron\Tools\NeuronToolManagerInterface;
use Drupal\node\Entity\Node;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockResponse;

/**
 * Tests the assistant tool that runs content reviews on the session's node.
 *
 * @group oe_ai_assistant_content_review
 */
class RunContentReviewToolTest extends ContentReviewKernelTestBase {

  /**
   * Tests that a session with no saved node runs nothing.
   */
  public function testNoNodeYet(): void {
    $this->createRule();

    $answer = $this->runTool($this->createSession($this->createUser()));

    $this->assertStringContainsString('Save the draft', $answer);
    $this->assertNoReviewRan();
  }

  /**
   * Tests that a session whose node was deleted runs nothing.
   */
  public function testDeletedNode(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    $session->getNode()->delete();
    $session = $this->reload($session);

    $answer = $this->runTool($session);

    $this->assertStringContainsString('Save the draft', $answer);
    $this->assertNoReviewRan();
  }

  /**
   * Tests that a user who may not run reviews is refused.
   */
  public function testNoPermission(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    $this->container->get('current_user')->setAccount($this->createUser(['access content']));

    $answer = $this->runTool($session);

    $this->assertStringContainsString('may not run', $answer);
    $this->assertNoReviewRan();
  }

  /**
   * Tests that the tool says so when no rule applies to the node.
   */
  public function testNoRule(): void {
    $answer = $this->runTool($this->sessionWithNode());

    $this->assertStringContainsString('No content review rule', $answer);
    $this->assertNoReviewRan();
  }

  /**
   * Tests that a forward draft revision is the one reviewed.
   */
  public function testReviewsLatestRevision(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    $draft = $session->getNode();
    $draft->setNewRevision();
    $draft->isDefaultRevision(FALSE);
    $draft->setTitle('The draft title');
    $draft->save();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));

    $this->runTool($this->reload($session));

    $log = MockAiProvider::getCallLog();
    $this->assertCount(1, $log);
    $this->assertStringContainsString('The draft title', $log[0]['messages'][0]['text']);
  }

  /**
   * Tests that a criterion already running from the sidebar is not run again.
   */
  public function testDoesNotDuplicateRunningReview(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));
    $orchestrator = $this->container->get('ai_content_review.orchestrator');
    $records = $orchestrator->runForSubject($session->getNode());
    // Stands in for a sidebar run still being driven.
    $running = reset($records);
    $running->setStatus(ReviewRecordInterface::STATUS_RUNNING);
    $running->save();
    $orchestrator->touchRun($running);

    $answer = $this->runTool($session);

    $this->assertStringContainsString('already running', $answer);
    $this->assertCount(1, MockAiProvider::getCallLog());
    $this->assertCount(1, $this->container->get('entity_type.manager')->getStorage('review_record')->loadMultiple());
  }

  /**
   * Tests the summary the assistant gets back.
   */
  public function testSummary(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));

    $answer = $this->runTool($session);

    $this->assertStringContainsString('Tone: complete, score 80, 1 suggestion', $answer);
    $this->assertStringContainsString($session->getNode()->toUrl('edit-form', ['absolute' => TRUE])->toString(), $answer);
  }

  /**
   * Tests that asking again about an unchanged revision reports its review.
   *
   * The orchestrator refuses a second run for the same revision and criterion
   * once one completed, as the sidebar offers Update instead.
   */
  public function testReportsTheReviewOfAnUnchangedRevision(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));
    $this->runTool($session);

    $answer = $this->runTool($session);

    $this->assertStringContainsString('Tone: complete, score 80, 1 suggestion', $answer);
    $this->assertStringContainsString('already reviewed', $answer);
    $this->assertCount(1, MockAiProvider::getCallLog());
  }

  /**
   * Tests that a revision saved after a review is reviewed again.
   */
  public function testReviewsNewRevision(): void {
    $this->createRule();
    $session = $this->sessionWithNode();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));
    $this->runTool($session);
    $node = $session->getNode();
    $node->setNewRevision();
    $node->setTitle('A changed title');
    $node->save();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(['score' => 60] + self::ANSWER)));

    $answer = $this->runTool($this->reload($session));

    $this->assertCount(2, MockAiProvider::getCallLog());
    $this->assertStringContainsString('Tone: complete, score 60', $answer);
    $this->assertStringNotContainsString('already reviewed', $answer);
  }

  /**
   * Tests that a criterion two rules share is run once and reported for both.
   */
  public function testSharedCriterionRunsOnce(): void {
    $this->createRule();
    $this->createRule(id: 'news_review_copy');
    $session = $this->sessionWithNode();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));

    $answer = $this->runTool($session);

    $this->assertCount(1, MockAiProvider::getCallLog());
    $this->assertSame(2, substr_count($answer, 'Tone: complete, score 80'));
  }

  /**
   * Tests that a review paused in the sidebar is left for the editor to resume.
   */
  public function testLeavesPausedReview(): void {
    $this->enableModules(['oe_ai_assistant_content_review_test']);
    ReviewRule::create([
      'id' => 'resumable',
      'label' => 'Resumable',
      'record_type' => 'internal',
      'entity_type' => 'node',
      'bundles' => ['oe_news'],
      'criteria' => [['plugin_id' => 'resumable', 'label' => 'Facts', 'configuration' => []]],
    ])->save();
    $session = $this->sessionWithNode();
    $orchestrator = $this->container->get('ai_content_review.orchestrator');
    $records = $orchestrator->runForSubject($session->getNode());
    // Stands in for a run whose browser stopped driving it.
    $paused = reset($records);
    $paused->setStatus(ReviewRecordInterface::STATUS_RUNNING);
    $paused->save();
    $orchestrator->releaseRun($paused);

    $answer = $this->runTool($session);

    $this->assertStringContainsString('Facts: paused', $answer);
    $storage = $this->container->get('entity_type.manager')->getStorage('review_record');
    $storage->resetCache();
    $this->assertCount(1, $storage->loadMultiple());
    $this->assertSame(ReviewRecordInterface::STATUS_RUNNING, $storage->load($paused->id())->getStatus());
  }

  /**
   * Tests that the editorial agent offers the tool.
   */
  public function testAgentHasTool(): void {
    $definition = $this->container->get(NeuronAgentManagerInterface::class)->getDefinition('editorial');

    $this->assertContains('content_review_run', $definition->tools);
  }

  /**
   * Creates a session bound to a new news item, as a saved draft leaves it.
   */
  private function sessionWithNode(): AiEditorialSessionInterface {
    $node = Node::create(['type' => 'oe_news', 'title' => 'A news title']);
    $node->save();
    $session = $this->createSession($this->createUser());
    $session->setNode((int) $node->id())->save();

    return $session;
  }

  /**
   * Loads the session again, as the next chat turn would.
   */
  private function reload(AiEditorialSessionInterface $session): AiEditorialSessionInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('ai_editorial_session');
    $storage->resetCache();

    return $storage->load($session->id());
  }

  /**
   * Calls the tool bound to the session.
   */
  private function runTool(AiEditorialSessionInterface $session): string {
    $tool = $this->container->get(NeuronToolManagerInterface::class)->createTool('content_review_run', ['session' => $session]);

    return (string) $tool();
  }

  /**
   * Asserts that no review record was made and no model was asked.
   */
  private function assertNoReviewRan(): void {
    $this->assertSame([], MockAiProvider::getCallLog());
    $this->assertSame([], $this->container->get('entity_type.manager')->getStorage('review_record')->loadMultiple());
  }

}
