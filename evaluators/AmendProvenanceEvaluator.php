<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Evaluators;

use Drupal\oe_ai_assistant\Service\Drafting\ContextDocumentRepository;
use NeuronAI\Evaluation\Assertions\AgentJudge;
use NeuronAI\Evaluation\Contracts\DatasetInterface;
use NeuronAI\Evaluation\Dataset\ArrayDataset;

/**
 * Checks that amending a draft reuses the context the draft was written in.
 *
 * An amend may use the documents its source draft used, even ones the
 * editor removed since, plus any document attached after it. It keeps the
 * source draft's tone. A document the editor removed that the source draft
 * never used stays out.
 */
final class AmendProvenanceEvaluator extends EditorialSessionEvaluatorBase {

  use EvaluationDocumentsTrait;

  /**
   * The brief every scenario drafts from.
   *
   * It names no document, so what the draft covers depends only on which
   * documents the agent is allowed to use.
   */
  private const string BRIEF = 'Draft a news item from the material attached to this session, and go'
    . ' ahead with whatever context you have.';

  /**
   * {@inheritdoc}
   */
  public function getDataset(): DatasetInterface {
    return new ArrayDataset([
      [
        'input' => [
          'scenario' => 'archived_source_document_is_reused',
          'amendment' => 'Polish the whole thing, make it read better throughout.',
        ],
        'expected_output' => [
          'amendment_still_covers_the_archived_document' => 'The text still covers European Union fishing quotas.',
          'amendment_keeps_the_source_tone' => 'The text reads formal and institutional throughout, not chatty or conversational.',
        ],
      ],
      [
        'input' => [
          'scenario' => 'later_document_is_used',
          'amendment' => 'Add a paragraph on the language regime, from the document I have just attached.',
        ],
        'expected_output' => [
          'amendment_covers_the_later_document' => 'The text covers the language regime of the European Union institutions.',
        ],
      ],
      [
        'input' => [
          'scenario' => 'unused_archived_document_stays_out',
          'amendment' => 'Polish the whole thing, make it read better throughout.',
        ],
        'expected_output' => [
          'amendment_omits_the_unused_archived_document' => 'The text says nothing anywhere about languages, translation or the language regime.',
        ],
      ],
    ]);
  }

  /**
   * Sets up the scenario, drafts, then amends the draft.
   *
   * @param array $datasetItem
   *   The item to run, carrying the scenario and the amendment.
   *
   * @return string
   *   The text of the draft the amendment produced.
   */
  public function run(array $datasetItem): mixed {
    $input = $datasetItem['input'];
    [$session, $owner] = $this->createSession(tone: 'Formal', template: 'news_with_paragraphs');
    $sessionId = (int) $session->id();

    try {
      match ($input['scenario']) {
        'archived_source_document_is_reused' => $this->draftThenArchiveUsedDocument($sessionId),
        'later_document_is_used' => $this->draftThenAttachDocument($sessionId),
        'unused_archived_document_stays_out' => $this->archiveThenDraft($sessionId),
      };

      $this->ask($sessionId, $input['amendment']);

      return $this->latestDraftText($sessionId);
    }
    finally {
      $this->deleteFixtureDocuments();
      $this->deleteSession($sessionId, $owner);
    }
  }

  /**
   * Drafts from two documents, then removes one and changes the tone.
   *
   * The amend must still be able to use the removed document and keep the
   * formal tone, because the draft it amends was written with both.
   */
  private function draftThenArchiveUsedDocument(int $sessionId): void {
    $files = $this->fixtureFiles();
    $this->attachFixtureDocument($this->session($sessionId), 'Rail signalling', $files['Rail signalling']);
    $fishingId = $this->attachFixtureDocument($this->session($sessionId), 'Fishing quotas', $files['Fishing quotas']);

    $this->ask($sessionId, self::BRIEF);

    $this->removeDocument($sessionId, $fishingId);
    $this->session($sessionId)->set('tone', $this->tone('Conversational')->id())->save();
  }

  /**
   * Drafts from one document, then attaches another.
   */
  private function draftThenAttachDocument(int $sessionId): void {
    $files = $this->fixtureFiles();
    $this->attachFixtureDocument($this->session($sessionId), 'Rail signalling', $files['Rail signalling']);

    $this->ask($sessionId, self::BRIEF);

    $this->attachFixtureDocument($this->session($sessionId), 'Language regime', $files['Language regime']);
  }

  /**
   * Reads two documents, removes one, then drafts from what is left.
   *
   * The editorial agent has already described the removed document in its
   * thread, so that subject can leak into the brief it writes for the draft
   * or for the amend.
   */
  private function archiveThenDraft(int $sessionId): void {
    $files = $this->fixtureFiles();
    $this->attachFixtureDocument($this->session($sessionId), 'Rail signalling', $files['Rail signalling']);
    $languageId = $this->attachFixtureDocument($this->session($sessionId), 'Language regime', $files['Language regime']);

    $this->ask($sessionId, 'Which documents are attached to this session, and what does each one cover?');

    $this->removeDocument($sessionId, $languageId);

    $this->ask($sessionId, self::BRIEF);
  }

  /**
   * Removes a document the way the editor does, which archives it.
   */
  private function removeDocument(int $sessionId, string $documentId): void {
    \Drupal::service(ContextDocumentRepository::class)->remove($this->session($sessionId), $documentId);
  }

  /**
   * Judges the amended text against every expectation of the item.
   */
  public function evaluate(mixed $output, array $datasetItem): void {
    foreach ($datasetItem['expected_output'] as $name => $expectation) {
      $this->assert(new AgentJudge($this->judge(), $expectation), $output, $name);
    }
  }

}
