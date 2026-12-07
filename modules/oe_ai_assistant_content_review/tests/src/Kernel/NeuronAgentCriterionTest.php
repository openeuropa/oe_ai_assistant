<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant_content_review\Kernel;

use Drupal\ai_content_review\Entity\ReviewRecordInterface;
use Drupal\Core\Form\FormState;
use Drupal\node\Entity\Node;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockResponse;

/**
 * Tests a review rule that runs a Neuron agent.
 *
 * @group oe_ai_assistant_content_review
 */
class NeuronAgentCriterionTest extends ContentReviewKernelTestBase {

  /**
   * Tests that a rule's run stores the agent's review as a record.
   */
  public function testSidebarRun(): void {
    $this->createRule();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));

    $record = $this->review();

    $this->assertSame(ReviewRecordInterface::STATUS_COMPLETE, $record->getStatus(), (string) $record->getErrorMessage());
    $this->assertEquals(80, $record->getScore());
    $this->assertSame('Fine.', $record->getExplanation());
    $this->assertCount(1, $record->getSuggestions());
  }

  /**
   * Tests that the agent is sent the rule's guidelines and the content.
   */
  public function testPromptHasGuidelinesAndContent(): void {
    $this->createRule();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));

    $this->review();

    $log = MockAiProvider::getCallLog();
    $this->assertCount(1, $log);
    $prompt = $log[0]['messages'][0]['text'];
    $this->assertStringContainsString('Check the tone.', $prompt);
    $this->assertStringContainsString('A news title', $prompt);
    $this->assertStringContainsString('text_replace', $prompt, 'The answer format names the installed suggestion types.');
  }

  /**
   * Tests that JSON wrapped in prose is still read.
   */
  public function testJsonInsideProse(): void {
    $this->createRule();
    $answer = "Here is my review:\n```json\n" . json_encode(self::ANSWER) . "\n```\nI hope it helps.";
    MockAiProvider::enqueue(new MockResponse($answer));

    $record = $this->review();

    $this->assertSame(ReviewRecordInterface::STATUS_COMPLETE, $record->getStatus(), (string) $record->getErrorMessage());
    $this->assertEquals(80, $record->getScore());
  }

  /**
   * Tests that an answer without JSON fails the record.
   */
  public function testNoJson(): void {
    $this->createRule();
    MockAiProvider::enqueue(new MockResponse('I cannot review this.'));

    $record = $this->review();

    $this->assertSame(ReviewRecordInterface::STATUS_FAILED, $record->getStatus());
    $this->assertCount(1, MockAiProvider::getCallLog(), 'The agent was asked.');
    $this->assertStringContainsString('JSON', (string) $record->getErrorMessage());
  }

  /**
   * Tests that a suggestion of an unknown type is dropped.
   */
  public function testUnknownSuggestionType(): void {
    $this->createRule();
    $answer = self::ANSWER;
    $answer['suggestions'][] = ['type' => 'nope', 'target' => 'title', 'rationale' => 'Made up.'];
    MockAiProvider::enqueue(new MockResponse((string) json_encode($answer)));

    $record = $this->review();

    $this->assertSame(ReviewRecordInterface::STATUS_COMPLETE, $record->getStatus(), (string) $record->getErrorMessage());
    $suggestions = $record->getSuggestions();
    $this->assertCount(1, $suggestions);
    $this->assertSame('text_replace', reset($suggestions)->getType());
  }

  /**
   * Tests that a rule naming an agent that does not exist fails the record.
   */
  public function testMissingAgent(): void {
    $this->createRule('missing');

    $record = $this->review();

    $this->assertSame(ReviewRecordInterface::STATUS_FAILED, $record->getStatus());
    $this->assertStringContainsString('missing', (string) $record->getErrorMessage());
    $this->assertSame([], MockAiProvider::getCallLog());
  }

  /**
   * Tests that the rule form offers review agents and no other agent.
   */
  public function testFormOffersReviewAgentsOnly(): void {
    $criterion = $this->container->get('plugin.manager.review_criterion')->createInstance('neuron_agent', []);

    $form = $criterion->buildConfigurationForm([], new FormState());

    $this->assertArrayHasKey('content_review', $form['agent_id']['#options']);
    $this->assertArrayNotHasKey('editorial', $form['agent_id']['#options']);
  }

  /**
   * Reviews a new news item the way the sidebar does and returns its record.
   */
  private function review(): ReviewRecordInterface {
    $node = Node::create(['type' => 'oe_news', 'title' => 'A news title']);
    $node->save();

    $records = $this->container->get('ai_content_review.orchestrator')->runForSubject($node);
    $this->assertCount(1, $records);

    return reset($records);
  }

}
