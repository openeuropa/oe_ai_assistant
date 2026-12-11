<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators;

use Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface;
use Drupal\oe_ai_assistant\Evaluators\Assertions\IsTrue;
use NeuronAI\Evaluation\Assertions\StringContains;
use NeuronAI\Evaluation\Contracts\DatasetInterface;
use NeuronAI\Evaluation\Dataset\ArrayDataset;

/**
 * Checks that one reply can store two drafts and name both of them.
 *
 * We count the drafts on the session instead of asserting on the trajectory.
 * ToolWasCalled passes as soon as drafting_draft_content is called once, so
 * it can't tell a reply that stored two drafts from one that stored one.
 */
final class SeveralDraftsInOneReplyEvaluator extends EditorialSessionEvaluatorBase {

  /**
   * {@inheritdoc}
   */
  public function getDataset(): DatasetInterface {
    return new ArrayDataset([
      [
        'input' => [
          'request' => 'Give me two drafts of a news item about European rail signalling, and go ahead with whatever context you have.',
        ],
        'expected_output' => [
          'draft_count' => 2,
        ],
      ],
    ]);
  }

  /**
   * Asks for two drafts in one request and counts the stored drafts.
   *
   * @param array $datasetItem
   *   The item to run, carrying the request under 'input'.
   *
   * @return array
   *   The turn that answers the request under 'turn', and the number of
   *   stored drafts under 'draft_count'.
   */
  public function run(array $datasetItem): array {
    $input = $datasetItem['input'];
    [$session, $owner] = $this->createSession(template: 'news_with_paragraphs');
    $sessionId = (int) $session->id();

    try {
      $trajectory = $this->ask($sessionId, $input['request']);

      // Read the count before the finally block deletes the session.
      $draftSession = $this->session($sessionId);
      assert($draftSession instanceof ContentCreationSessionInterface);

      return [
        'turn' => $trajectory,
        'draft_count' => $draftSession->countDrafts(),
      ];
    }
    finally {
      $this->deleteSession($sessionId, $owner);
    }
  }

  /**
   * Scores the number of stored drafts and the names the reply gives them.
   *
   * @param mixed $output
   *   The turn and the number of stored drafts, as run() returns them.
   * @param array $datasetItem
   *   The item that ran, with the expected draft count under
   *   'expected_output'.
   */
  public function evaluate(mixed $output, array $datasetItem): void {
    $expected = $datasetItem['expected_output'];

    $this->assert(
      new IsTrue(sprintf('Expected %d stored drafts, found %d.', $expected['draft_count'], $output['draft_count'])),
      $output['draft_count'] === $expected['draft_count'],
      'two_drafts_stored',
    );

    $this->assert(
      new StringContains('Draft 1.0'),
      $output['turn']->finalAnswer(),
      'names_draft_1',
    );

    $this->assert(
      new StringContains('Draft 2.0'),
      $output['turn']->finalAnswer(),
      'names_draft_2',
    );
  }

}
