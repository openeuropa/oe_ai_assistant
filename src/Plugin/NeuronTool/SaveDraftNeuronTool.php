<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\NeuronTool;

use Drupal\ai_neuron\Attribute\NeuronTool;
use Drupal\ai_neuron\Tools\NeuronToolPluginBase;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant\Exception\ActionException;
use Drupal\oe_ai_assistant\Service\DraftSaverInterface;
use Drupal\oe_ai_assistant\Utility\DraftVersion;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolProperty;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Saves a stored draft of the session once the editor has confirmed.
 *
 * Every call is held for the editor's decision before it reaches
 * __invoke(), so nothing is written until the editor agrees. A call that
 * names no draft is held too, and answers its error once they decide.
 */
#[NeuronTool(
  id: SaveDraftNeuronTool::TOOL_ID,
  description: 'Saves a stored draft of this session as an unpublished revision of the content'
  . ' item. The editor confirms on the card before anything is written. Call it with the'
  . ' version of the draft ("Draft 2.0" is version "2.0"). Report what the result says: a nodeId'
  . ' means saved, an error means not saved, and a cancelled call means the editor chose not'
  . ' to save it. Never say a draft is saved before the result arrives. A cancelled call'
  . ' applies to that request only; call it again when the editor asks to save again.',
  label: new TranslatableMarkup('Save draft'),
  context_definitions: [
    'session' => new EntityContextDefinition(
      data_type: 'entity:ai_editorial_session',
      label: new TranslatableMarkup('Editorial session'),
    ),
  ],
)]
final class SaveDraftNeuronTool extends NeuronToolPluginBase {

  /**
   * The ID this tool is registered under.
   */
  public const string TOOL_ID = 'drafting_save_draft';

  /**
   * What the model reads when the editor cancels a save.
   *
   * It has no closing period, because Neuron's rejection wrapper adds one.
   */
  public const string CANCELLED = 'The editor cancelled this save, so nothing was written. A later request to save is a new request: call ' . self::TOOL_ID . ' again';

  /**
   * The saver that writes the node.
   */
  private DraftSaverInterface $draftSaver;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->draftSaver = $container->get(DraftSaverInterface::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getNeuron(): Tool {
    $tool = parent::getNeuron();
    // Neuron asks the policy again on the pass that applies the decision.
    // A policy that reads the session can answer differently on those two
    // passes, and a draft that appeared in between would then be saved
    // with nobody deciding it. So the answer depends on nothing: every
    // call waits, and one that names no draft reports its error after.
    $tool->withApprovalPolicy(static fn (): string => 'The editor confirms before a draft is saved.');

    return $tool;
  }

  /**
   * Saves the draft of the given version.
   *
   * @return array
   *   The version as "major.minor", with 'nodeId' and 'previewUrl' when the
   *   draft was saved or 'error' when it was not.
   */
  public function __invoke(string $version): array {
    // The model may ask for "2" when the stored draft is "2.0". The app marks
    // a rail tab as saved by matching the 'version' we return against the
    // stored one, so returning "2" would leave the tab unmarked.
    $version = DraftVersion::normalize($version);
    // A draft gone since the request lets the call run without a decision.
    $draft = $this->draftWithFields($version);
    if ($draft === NULL) {
      return [
        'version' => $version,
        'error' => sprintf('Draft %s does not exist in this session.', DraftVersion::normalize($version)),
      ];
    }

    try {
      $result = $this->draftSaver->save($this->getContextValue('session'), $draft['fields'], $draft['templateId'], $version);
    }
    catch (ActionException $e) {
      return ['version' => $version, 'error' => $e->getMessage()];
    }

    return ['version' => $version] + $result;
  }

  /**
   * {@inheritdoc}
   */
  protected function properties(): array {
    return [
      new ToolProperty('version', PropertyType::STRING, 'The version of the draft to save, e.g. "1.0" or "1.1".', TRUE),
    ];
  }

  /**
   * Reads the stored draft of a version, when it has fields to save.
   *
   * @param mixed $version
   *   The version the call names.
   *
   * @return array|null
   *   The draft's fields and template ID, or NULL when there is none.
   */
  private function draftWithFields(mixed $version): ?array {
    $draft = $this->getContextValue('session')->getDraftContent((string) $version);

    return $draft === NULL || $draft['fields'] === [] ? NULL : $draft;
  }

}
