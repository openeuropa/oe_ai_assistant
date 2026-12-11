<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant_content_review\Plugin\NeuronAgent;

use Drupal\ai_neuron\Agent\NeuronAgentPluginBase;
use Drupal\ai_neuron\Attribute\NeuronAgent;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant_content_review\ContentReviewAgentInterface;

/**
 * Reviews content against the guidelines of a content review rule.
 *
 * Each review is one question and one answer, so the agent keeps no
 * conversation.
 */
#[NeuronAgent(
  id: ContentReviewNeuronAgent::PLUGIN_ID,
  label: new TranslatableMarkup('Content review'),
  description: new TranslatableMarkup("Reviews content against a review rule's guidelines."),
  operation_type: 'chat',
  enable_message_store: FALSE,
  enable_persistence: FALSE,
)]
final class ContentReviewNeuronAgent extends NeuronAgentPluginBase implements ContentReviewAgentInterface {

  public const string PLUGIN_ID = 'content_review';

  /**
   * {@inheritdoc}
   */
  protected function instructions(): string {
    return 'You review content for the editors of a CMS. '
      . 'Judge the content only against the guidelines you are given, and score it as they say. '
      . 'Suggest a change only where the content breaks a guideline, and quote the content exactly. '
      . 'Answer in the format the message asks for, and with nothing else.';
  }

}
