<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators;

use NeuronAI\Evaluation\Assertions\AgentJudge;
use NeuronAI\Evaluation\Assertions\StringContains;
use NeuronAI\Evaluation\Contracts\DatasetInterface;
use NeuronAI\Evaluation\Dataset\ArrayDataset;

/**
 * Checks that a field group drafter looks up the session's own documents.
 *
 * The drafters run as sub-agents on threads of their own, so their tool
 * calls don't show up in the Trajectory that ask() returns. We read the
 * session's stored conversation instead to see what they called.
 */
final class DrafterReadsDocumentsEvaluator extends EditorialSessionEvaluatorBase {

  use EvaluationDocumentsTrait;

  /**
   * {@inheritdoc}
   */
  public function getDataset(): DatasetInterface {
    return new ArrayDataset([
      [
        'input' => [
          'document' => 'Rail signalling',
          'brief' => 'Draft a news item from the material attached to this session, and go'
          . ' ahead with whatever context you have.',
        ],
        'expected_output' => [
          'draft_covers_the_document' => 'The draft is about European rail signalling.',
        ],
      ],
    ]);
  }

  /**
   * Attaches the fixture, asks for a draft, and reports what a drafter did.
   *
   * @param array $datasetItem
   *   The dataset item, with the document title and the brief under
   *   'input'.
   *
   * @return array
   *   The draft's text under 'draft', and the drafters' tool names, one per
   *   line, under 'drafter_tools'.
   */
  public function run(array $datasetItem): array {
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

      $this->ask($sessionId, $input['brief']);

      $output = [
        'draft' => $this->latestDraftText($sessionId),
        'drafter_tools' => implode("\n", $this->drafterToolNames($sessionId)),
      ];
    }
    finally {
      $this->deleteFixtureDocuments();
      $this->deleteSession($sessionId, $owner);
    }

    return $output;
  }

  /**
   * Returns the names of every tool a field group drafter called.
   *
   * Every drafter run writes to a thread of its own, and we don't know the
   * run IDs from here. GroupDrafterNeuronAgent::threadKey() puts '.group_'
   * in each of those thread IDs and no other agent's key contains it, so
   * matching on it picks out all the drafter threads. Names come from
   * getToolResults(), so a call only counts once it returned a result.
   *
   * @param int $sessionId
   *   The session whose conversation to read.
   *
   * @return array
   *   One name per settled call, repeats included.
   */
  private function drafterToolNames(int $sessionId): array {
    $names = [];
    foreach ($this->session($sessionId)->conversationThreads() as $threadId => $rows) {
      if (!str_contains($threadId, '.group_')) {
        continue;
      }

      foreach ($rows as $row) {
        foreach ($row->getToolResults() as $result) {
          $names[] = $result['name'];
        }
      }
    }

    return $names;
  }

  /**
   * Checks a drafter listed the session's documents and the draft uses one.
   *
   * @param mixed $output
   *   The draft's text and the drafters' tool names, as run() returns them.
   * @param array $datasetItem
   *   The item that ran, with the criteria under 'expected_output'.
   */
  public function evaluate(mixed $output, array $datasetItem): void {
    $expected = $datasetItem['expected_output'];

    $this->assert(
      new StringContains('context_get_session_documents'),
      $output['drafter_tools'],
      'drafter_listed_documents',
    );
    $this->assert(
      new AgentJudge($this->judge(), $expected['draft_covers_the_document']),
      $output['draft'],
      'draft_covers_the_document',
    );
  }

}
