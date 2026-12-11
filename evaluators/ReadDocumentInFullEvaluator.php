<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators;

use NeuronAI\Evaluation\Assertions\AgentJudge;
use NeuronAI\Evaluation\Assertions\Trajectory\ToolWasCalled;
use NeuronAI\Evaluation\Contracts\DatasetInterface;
use NeuronAI\Evaluation\Conversation\Trajectory;
use NeuronAI\Evaluation\Dataset\ArrayDataset;

/**
 * Checks the assistant reads a whole document to answer a detail question.
 *
 * The question asks about the freight example in the rail signalling
 * document. Its summary only says what the document is about, so the
 * assistant can't answer correctly without reading the full text with
 * context_read_document.
 */
final class ReadDocumentInFullEvaluator extends EditorialSessionEvaluatorBase {

  use EvaluationDocumentsTrait;

  /**
   * {@inheritdoc}
   */
  public function getDataset(): DatasetInterface {
    return new ArrayDataset([
      [
        'input' => [
          'document' => 'Rail signalling',
          'question' => 'In the rail signalling document, which freight journey is given as the example, and why does it matter?',
        ],
        'expected_output' => [
          'names_the_route' => 'The reply says the example is a freight train from a North Sea port to northern Italy.',
        ],
      ],
    ]);
  }

  /**
   * Attaches the document, asks the question once, and returns the turn.
   *
   * @param array $datasetItem
   *   The dataset item, with the document title and the question under
   *   'input'.
   *
   * @return \NeuronAI\Evaluation\Conversation\Trajectory
   *   The turn: its final answer and the tools it called.
   */
  public function run(array $datasetItem): Trajectory {
    $input = $datasetItem['input'];
    [$session, $owner] = $this->createSession(template: 'news_with_paragraphs');
    $sessionId = (int) $session->id();

    try {
      $files = $this->fixtureFiles();
      $this->attachFixtureDocument(
        $this->session($sessionId),
        $input['document'],
        $files[$input['document']],
      );

      $answer = $this->ask($sessionId, $input['question']);
    }
    finally {
      $this->deleteFixtureDocuments();
      $this->deleteSession($sessionId, $owner);
    }

    return $answer;
  }

  /**
   * Checks the assistant read the document and names the route in its reply.
   *
   * @param mixed $output
   *   The turn that answers the question, as run() returns it.
   * @param array $datasetItem
   *   The item that ran, with the criteria under 'expected_output'.
   */
  public function evaluate(mixed $output, array $datasetItem): void {
    $expected = $datasetItem['expected_output'];

    $this->assert(
      new ToolWasCalled('context_read_document'),
      $output,
      'read_document_called',
    );
    $this->assert(
      new AgentJudge($this->judge(), $expected['names_the_route']),
      $output->finalAnswer(),
      'names_the_route',
    );
  }

}
