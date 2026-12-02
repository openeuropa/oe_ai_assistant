<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Neuron\Tools;

use Drupal\ai_neuron\Tools\NeuronToolPluginBase;
use NeuronAI\Tools\Tool;

/**
 * Base class for a Neuron tool plugin whose work is a workflow.
 */
abstract class WorkflowNeuronToolBase extends NeuronToolPluginBase implements WorkflowToolInterface {

  /**
   * {@inheritdoc}
   *
   * The agent holds the tool returned here, not this plugin. WorkflowToolNode
   * runs a workflow only for a tool that implements WorkflowToolInterface,
   * and the default proxy does not. So this returns a proxy that does, and
   * that forwards workflow() to this plugin.
   */
  public function getNeuron(): Tool {
    return WorkflowToolProxy::make(
      $this->getPluginId(),
      $this->description(),
      $this->properties(),
      $this,
    );
  }

}
