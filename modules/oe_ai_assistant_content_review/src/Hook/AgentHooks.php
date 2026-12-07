<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant_content_review\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\oe_ai_assistant\Plugin\NeuronAgent\EditorialNeuronAgent;
use Drupal\oe_ai_assistant_content_review\Plugin\NeuronTool\RunContentReviewNeuronTool;

/**
 * Gives the editorial agent the content review tool.
 */
final class AgentHooks {

  /**
   * Implements hook_ai_neuron_agent_info_alter().
   */
  #[Hook('ai_neuron_agent_info_alter')]
  public function agentInfoAlter(array &$definitions): void {
    if (isset($definitions[EditorialNeuronAgent::PLUGIN_ID])) {
      $definitions[EditorialNeuronAgent::PLUGIN_ID]->tools[] = RunContentReviewNeuronTool::TOOL_ID;
    }
  }

}
