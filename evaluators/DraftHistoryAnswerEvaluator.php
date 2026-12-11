<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators;

use Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface;
use NeuronAI\Evaluation\Assertions\StringContains;
use NeuronAI\Evaluation\Assertions\Trajectory\ToolWasCalled;
use NeuronAI\Evaluation\Contracts\DatasetInterface;
use NeuronAI\Evaluation\Conversation\Trajectory;
use NeuronAI\Evaluation\Dataset\ArrayDataset;

/**
 * Checks that the assistant can say which tone an earlier draft used.
 *
 * We change the session's tone after the draft is stored, so an agent that
 * answers from the current tone says "Technical" instead of "Formal". The
 * right answer is the tone drafting_get_history returns for that draft.
 */
final class DraftHistoryAnswerEvaluator extends EditorialSessionEvaluatorBase {

  /**
   * {@inheritdoc}
   */
  public function getDataset(): DatasetInterface {
    return new ArrayDataset([
      [
        'input' => [
          'tone' => 'Formal',
          'changed_tone' => 'Technical',
          'brief' => 'Draft a news item about European rail signalling, and go ahead with whatever context you have.',
          'question' => 'Which tone was Draft 1 written in?',
        ],
        'expected_output' => [
          'tone_of_draft' => 'Formal',
        ],
      ],
    ]);
  }

  /**
   * Asks about the draft after the tone of the session has changed.
   *
   * @param array $datasetItem
   *   The item to run, carrying the tones, the brief and the question under
   *   'input'.
   *
   * @return \NeuronAI\Evaluation\Conversation\Trajectory
   *   The turn that answers the question.
   */
  public function run(array $datasetItem): Trajectory {
    $input = $datasetItem['input'];
    [$session, $owner] = $this->createSession(tone: $input['tone'], template: 'news_with_paragraphs');
    $sessionId = (int) $session->id();

    try {
      $this->ask($sessionId, $input['brief']);

      // Fail here if the brief didn't store exactly one draft. Otherwise
      // there's no "Draft 1" to ask about, and a drafting failure would be
      // scored as a wrong answer.
      $draftSession = $this->session($sessionId);
      assert($draftSession instanceof ContentCreationSessionInterface);
      $draftCount = $draftSession->countDrafts();
      if ($draftCount !== 1) {
        throw new \RuntimeException(sprintf('The brief stored %d drafts, expected 1.', $draftCount));
      }

      $this->setTone($sessionId, $input['changed_tone']);

      return $this->ask($sessionId, $input['question']);
    }
    finally {
      $this->deleteSession($sessionId, $owner);
    }
  }

  /**
   * Scores the answer on the tool it called and on the tone it names.
   *
   * @param mixed $output
   *   The turn that answers the question, as run() returns it.
   * @param array $datasetItem
   *   The item that ran, with the tone to name under 'expected_output'.
   */
  public function evaluate(mixed $output, array $datasetItem): void {
    $expected = $datasetItem['expected_output'];

    // The activity record also shows the tone before the change, so an agent
    // using context_get_session_activity can name the right tone too. Check
    // that it used drafting_get_history, the tool meant for draft questions.
    $this->assert(
      new ToolWasCalled('drafting_get_history'),
      $output,
      'draft_history_called',
    );

    $this->assert(
      new StringContains($expected['tone_of_draft']),
      $output->finalAnswer(),
      'tone_of_draft',
    );
  }

}
