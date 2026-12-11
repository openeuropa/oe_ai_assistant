<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant_content_review_test\Plugin\ReviewCriterion;

use Drupal\ai_content_review\Attribute\ReviewCriterion;
use Drupal\ai_content_review\Entity\ReviewRecordInterface;
use Drupal\ai_content_review\Plugin\ReviewCriterion\CriterionResult;
use Drupal\ai_content_review\Plugin\ReviewCriterion\ReviewCriterionBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A criterion that always holds turns a paused run could resume from.
 */
#[ReviewCriterion(
  id: 'resumable',
  label: new TranslatableMarkup('Resumable'),
  description: new TranslatableMarkup('Always has a run to resume.'),
)]
final class ResumableCriterion extends ReviewCriterionBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(ReviewRecordInterface $record): CriterionResult {
    return CriterionResult::skipped('Nothing to judge.');
  }

  /**
   * {@inheritdoc}
   */
  public function hasResumableRun(ReviewRecordInterface $record, string $input_hash = ''): bool {
    return TRUE;
  }

}
