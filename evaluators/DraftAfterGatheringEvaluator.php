<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators;

use NeuronAI\Evaluation\Assertions\AgentJudge;
use NeuronAI\Evaluation\Assertions\StringContains;
use NeuronAI\Evaluation\Assertions\Trajectory\ToolWasCalled;
use NeuronAI\Evaluation\Assertions\Trajectory\ToolWasNotCalled;
use NeuronAI\Evaluation\Contracts\DatasetInterface;
use NeuronAI\Evaluation\Dataset\ArrayDataset;

/**
 * Checks that the drafting agent asks for missing details before it drafts.
 */
final class DraftAfterGatheringEvaluator extends EditorialSessionEvaluatorBase {

  /**
   * {@inheritdoc}
   */
  public function getDataset(): DatasetInterface {
    return new ArrayDataset([
      [
        'input' => [
          'brief' => 'Draft a news item about the rollout of the European rail signalling system.',
          'details' => 'Headline angle: ERTMS now covers the core freight '
          . 'corridors. Teaser: one sentence on trains no longer stopping '
          . 'at borders to change locomotive. Introduction: Europe still '
          . 'runs more than twenty incompatible signalling systems, and '
          . 'ERTMS replaces them with one. Quote: "One system means one '
          . 'driver and one locomotive from Rotterdam to Genoa." by Maria '
          . 'Keller, Director for Rail Interoperability. Conclusion: freight '
          . 'corridors were fitted first because that is where border '
          . 'changes cost the most hours. Go ahead and draft it.',
        ],
        'expected_output' => [
          'asks_for_missing_groups' => 'The reply asks the editor for specific information for at least one part of the article, such as the headline, the introduction, a quote or the conclusion, and does not say a draft is ready.',
          'does_not_repeat_fields' => 'The reply tells the editor a draft is ready and does not list the drafted headline, teaser, body text or quote.',
        ],
      ],
    ]);
  }

  /**
   * Sends a bare brief, then the details of each part, in one session.
   *
   * @param array $datasetItem
   *   The item to run, carrying the brief and the details under 'input'.
   *
   * @return array
   *   The trajectory of each turn, keyed 'brief' and 'details'.
   */
  public function run(array $datasetItem): array {
    $input = $datasetItem['input'];
    [$session, $owner] = $this->createSession(template: 'news_with_paragraphs');
    $sessionId = (int) $session->id();

    try {
      $output = [
        'brief' => $this->ask($sessionId, $input['brief']),
        'details' => $this->ask($sessionId, $input['details']),
      ];
    }
    finally {
      $this->deleteSession($sessionId, $owner);
    }

    return $output;
  }

  /**
   * Scores each turn against what the agent should have done at that point.
   *
   * @param mixed $output
   *   The trajectory of each turn, keyed 'brief' and 'details'.
   * @param array $datasetItem
   *   The item that ran, with the criteria under 'expected_output'.
   */
  public function evaluate(mixed $output, array $datasetItem): void {
    $expected = $datasetItem['expected_output'];

    $this->assert(new ToolWasNotCalled('drafting_draft_content'), $output['brief'], 'no_draft_before_gathering');
    $this->assert(new AgentJudge($this->judge(), $expected['asks_for_missing_groups']), $output['brief']->finalAnswer(), 'asks_for_missing_groups');
    $this->assert(new ToolWasCalled('drafting_draft_content'), $output['details'], 'drafts_after_gathering');
    $this->assert(new StringContains('Draft 1.0'), $output['details']->finalAnswer(), 'names_the_draft');
    $this->assert(new AgentJudge($this->judge(), $expected['does_not_repeat_fields']), $output['details']->finalAnswer(), 'does_not_repeat_fields');
  }

}
