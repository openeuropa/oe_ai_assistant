<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant_content_review\Plugin\NeuronTool;

use Drupal\ai_content_review\Entity\ReviewRecordInterface;
use Drupal\ai_content_review\InputHasherInterface;
use Drupal\ai_content_review\ReviewOrchestrator;
use Drupal\ai_content_review\ReviewRecordLoaderInterface;
use Drupal\ai_content_review\ReviewRecordTypePluginManager;
use Drupal\ai_neuron\Attribute\NeuronTool;
use Drupal\ai_neuron\Tools\NeuronToolPluginBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs the content review rules on the node the session saved its draft to.
 *
 * The reviews are the ones the edit form sidebar runs, with the same records,
 * so the editor reads and applies them there.
 */
#[NeuronTool(
  id: RunContentReviewNeuronTool::TOOL_ID,
  description: "Runs the site's content review rules on the content this session saved to the CMS, and returns each review's"
  . ' result. Use it when the editor asks to review, check or score the saved content. It changes nothing: to rework'
  . ' a draft, call drafting_amend_draft instead.',
  label: new TranslatableMarkup('Run content review'),
  context_definitions: [
    'session' => new EntityContextDefinition(
      data_type: 'entity:ai_editorial_session',
      label: new TranslatableMarkup('Editorial session'),
    ),
  ],
)]
final class RunContentReviewNeuronTool extends NeuronToolPluginBase {

  public const string TOOL_ID = 'content_review_run';

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountProxyInterface $currentUser,
    #[Autowire(service: 'ai_content_review.orchestrator')]
    private readonly ReviewOrchestrator $orchestrator,
    private readonly ReviewRecordTypePluginManager $recordTypes,
    private readonly ReviewRecordLoaderInterface $recordLoader,
    private readonly InputHasherInterface $inputHasher,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * Runs every criterion of the rules that apply, and summarises the results.
   */
  public function __invoke(): string {
    $node = $this->latestRevision($this->getContextValue('session')->getNode());
    if ($node === NULL) {
      return 'There is no saved content to review yet. Save the draft to the CMS first, then ask again.';
    }
    if (!$this->currentUser->hasPermission('run reviews') || !$node->access('view', $this->currentUser)) {
      return 'The editor may not run content reviews on this content.';
    }
    $type = $this->recordTypes->getTypeForSubject($node);
    $rules = $type->rulesFor($node);
    if ($rules === []) {
      return 'No content review rule applies to this content.';
    }

    $latest = $this->recordLoader->loadLatestForSubject($node);
    $lines = [];
    foreach ($rules as $rule) {
      foreach ($rule->getCriteria() as $criterion) {
        $hash = $this->inputHasher->hash($criterion['configuration'] ?? []);
        $previous = $latest[$hash] ?? NULL;
        // A review of another revision says nothing about this one.
        $line = $previous === NULL || $type->subjectChangedSince($previous, $node) ? NULL : $this->describeOpenOrFinished($previous);
        if ($line !== NULL) {
          $lines[] = $line;
          continue;
        }
        try {
          $record = $this->orchestrator->runCriterion(
            $node,
            $criterion,
            ReviewRecordInterface::TRIGGERED_BY_MANUAL,
            ReviewRecordInterface::MODALITY_INTERACTIVE,
          );
          if ($record !== NULL) {
            $lines[] = $this->describe($record);
          }
        }
        catch (\InvalidArgumentException) {
          // The orchestrator's duplicate guard: another rule with the same
          // criterion, or a sidebar run, got there first. Report that run.
          $blocking = $this->recordLoader->loadLatestForSubject($node)[$hash] ?? NULL;
          $lines[] = ($blocking !== NULL ? $this->describeOpenOrFinished($blocking) : NULL)
            ?? sprintf('- %s: not run, another review of this content is open.', $criterion['label'] ?? '');
        }
      }
    }
    $lines[] = 'The editor reads and applies the reviews in the sidebar of the edit form: '
      . $node->toUrl('edit-form', ['absolute' => TRUE])->toString();

    return implode("\n", $lines);
  }

  /**
   * Loads the latest revision of the node, a forward draft included.
   */
  private function latestRevision(?NodeInterface $node): ?NodeInterface {
    if ($node === NULL) {
      return NULL;
    }
    /** @var \Drupal\Core\Entity\RevisionableStorageInterface $storage */
    $storage = $this->entityTypeManager->getStorage('node');
    $revision = $storage->loadRevision($storage->getLatestRevisionId($node->id()));

    return $revision instanceof NodeInterface ? $revision : NULL;
  }

  /**
   * Describes the record a new run would duplicate, or NULL if none would.
   */
  private function describeOpenOrFinished(ReviewRecordInterface $record): ?string {
    $label = $record->getCriterionLabel();
    $finished = [ReviewRecordInterface::STATUS_COMPLETE, ReviewRecordInterface::STATUS_SKIPPED];

    return match (TRUE) {
      $this->orchestrator->openRunState($record) === ReviewRecordInterface::STATUS_RUNNING => sprintf('- %s: already running.', $label),
      $this->orchestrator->openRunState($record) === ReviewRecordInterface::STATUS_PAUSED => sprintf('- %s: paused. The editor resumes it in the sidebar.', $label),
      in_array($record->getStatus(), $finished, TRUE) => $this->describe($record) . ' This revision was already reviewed.',
      default => NULL,
    };
  }

  /**
   * Describes one review record in a line.
   */
  private function describe(ReviewRecordInterface $record): string {
    $label = $record->getCriterionLabel();
    if ($record->getStatus() === ReviewRecordInterface::STATUS_FAILED) {
      return sprintf('- %s: failed (%s).', $label, $record->getErrorMessage() ?? 'no reason given');
    }
    $count = count($record->getSuggestions());

    return sprintf(
      '- %s: %s, score %s, %d %s.',
      $label,
      $record->getStatus(),
      $record->getScore() ?? 'none',
      $count,
      $count === 1 ? 'suggestion' : 'suggestions',
    );
  }

}
