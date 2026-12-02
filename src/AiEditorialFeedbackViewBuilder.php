<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Drupal\oe_ai_assistant\Plugin\NeuronTool\SaveDraftNeuronTool;
use Drupal\oe_ai_assistant\Utility\MessageContent;

/**
 * View builder that shows what a feedback is about.
 *
 * The fields of a feedback say how a conversation row was rated, but not
 * which row. A Neuron message has no label to put in its place, so the build
 * adds the text of the reply, or the version the save recorded.
 */
class AiEditorialFeedbackViewBuilder extends EntityViewBuilder {

  /**
   * {@inheritdoc}
   */
  protected function alterBuild(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, $view_mode): void {
    parent::alterBuild($build, $entity, $display, $view_mode);
    assert($entity instanceof AiEditorialFeedbackInterface);

    $target = $this->targetOf($entity);
    if ($target === NULL) {
      return;
    }

    $build['target'] = [
      '#type' => 'item',
      '#title' => $this->t('About'),
      '#plain_text' => $target,
      '#weight' => -10,
    ];
  }

  /**
   * Describes the conversation row a feedback is about.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface $feedback
   *   The feedback to read.
   *
   * @return string|null
   *   The text of the reply, or the version the save recorded. NULL when the
   *   row is gone, or when it holds neither.
   */
  private function targetOf(AiEditorialFeedbackInterface $feedback): ?string {
    $row = $feedback->getMessage();
    if ($row === NULL) {
      return NULL;
    }

    if ($feedback->bundle() === 'message') {
      $text = MessageContent::toText((array) ($row->getContent() ?? []));

      return $text === '' ? NULL : $text;
    }

    foreach ($row->getToolResults() as $result) {
      if (($result['name'] ?? '') !== SaveDraftNeuronTool::TOOL_ID) {
        continue;
      }
      $saved = is_array($result['result'] ?? NULL) ? $result['result'] : [];
      // A save that failed records the version it was asked for next to its
      // error, and names a draft the session never stored.
      if (isset($saved['version']) && !isset($saved['error'])) {
        return (string) $this->t('Draft @version', ['@version' => $saved['version']]);
      }
    }

    return NULL;
  }

}
