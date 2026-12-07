<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant_content_review\Plugin\ReviewCriterion;

use Drupal\ai_content_review\Attribute\ReviewCriterion;
use Drupal\ai_content_review\Entity\ReviewRecordInterface;
use Drupal\ai_content_review\Plugin\ReviewCriterion\CriterionResult;
use Drupal\ai_content_review\Plugin\ReviewCriterion\ReviewCriterionBase;
use Drupal\ai_content_review\ReviewPromptBuilderInterface;
use Drupal\ai_content_review\ReviewResponseNormalizerInterface;
use Drupal\ai_content_review\Tool\ReviewToolContract;
use Drupal\ai_neuron\Agent\NeuronAgentManagerInterface;
use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant_content_review\ContentReviewAgentInterface;
use Drupal\oe_ai_assistant_content_review\Plugin\NeuronAgent\ContentReviewNeuronAgent;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\StructuredOutput\JsonExtractor;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Evaluates content by running a Neuron review agent.
 *
 * The run is synchronous: one model call, so the inherited startRun(),
 * stepRun() and hasResumableRun() apply and nothing is persisted.
 *
 * Configuration keys:
 *   - agent_id (string): The Neuron agent to run. It implements
 *     ContentReviewAgentInterface.
 *   - prompt_template (string): The guidelines the agent reviews against.
 *   - example_groups (array): Scored examples, in the shape agent_based keeps.
 */
#[ReviewCriterion(
  id: 'neuron_agent',
  label: new TranslatableMarkup('Neuron agent criterion'),
  description: new TranslatableMarkup('Evaluates content by running a Neuron review agent of the editorial assistant.'),
)]
final class NeuronAgentCriterion extends ReviewCriterionBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly NeuronAgentManagerInterface $agentManager,
    private readonly ReviewPromptBuilderInterface $promptBuilder,
    private readonly ReviewResponseNormalizerInterface $responseNormalizer,
    private readonly PluginManagerInterface $suggestionManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(NeuronAgentManagerInterface::class),
      $container->get('ai_content_review.prompt_builder'),
      $container->get('ai_content_review.response_normalizer'),
      $container->get('plugin.manager.review_suggestion'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'agent_id' => ContentReviewNeuronAgent::PLUGIN_ID,
      'prompt_template' => '',
      'example_groups' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $options = [];
    foreach ($this->agentManager->getDefinitions() as $id => $definition) {
      if (is_subclass_of($definition->getClass(), ContentReviewAgentInterface::class)) {
        $options[$id] = (string) ($definition->label ?? $id);
      }
    }
    asort($options);

    $form['agent_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Review agent'),
      '#options' => $options,
      '#default_value' => $this->configuration['agent_id'],
      '#required' => TRUE,
      '#weight' => 0,
    ];
    $form['guidelines'] = $this->buildGuidelinesElement(
      (string) $this->configuration['prompt_template'],
      $this->t('What the agent checks and how it scores.'),
    );

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::submitConfigurationForm($form, $form_state);
    $this->configuration['prompt_template'] = (string) ($this->configuration['guidelines']['prompt_template'] ?? '');
    // The rule form re-parents the examples UI to example_groups.
    $this->configuration['example_groups'] = $this->promptBuilder->normalizeExampleGroups((array) ($this->configuration['example_groups'] ?? []));
    $this->configuration = array_intersect_key($this->configuration, $this->defaultConfiguration());
  }

  /**
   * {@inheritdoc}
   */
  public function execute(ReviewRecordInterface $record): CriterionResult {
    try {
      return $this->review($record);
    }
    catch (\Throwable $e) {
      return CriterionResult::failed($e->getMessage());
    }
  }

  /**
   * Asks the agent for a review and maps its answer to a result.
   *
   * @throws \Throwable
   *   Anything the agent, its provider or the normalizer raises.
   */
  private function review(ReviewRecordInterface $record): CriterionResult {
    $agentId = (string) $this->configuration['agent_id'];
    if (!$this->agentManager->hasDefinition($agentId)) {
      return CriterionResult::failed(sprintf('The Neuron agent "%s" does not exist.', $agentId));
    }

    $prompt = $this->promptBuilder->compilePrompt($this->configuration, $record->getType()->buildReviewContext($record))
      . "\n\n" . $this->answerFormat();
    $answer = $this->agentManager->createAgent($agentId)
      ->chat(new UserMessage($prompt))
      ->getMessage()
      ?->getContent();

    $json = (new JsonExtractor())->getJson((string) $answer);
    $data = $json === NULL ? NULL : json_decode($json, TRUE);
    if (!is_array($data)) {
      return CriterionResult::failed(sprintf('The Neuron agent "%s" answered without a JSON object.', $agentId));
    }

    $result = ReviewToolContract::toResultArray($data);
    // A suggestion of a type the site does not have would fail when applied.
    $result['suggestions'] = array_values(array_filter(
      $result['suggestions'],
      fn (array $suggestion): bool => $this->suggestionManager->hasDefinition((string) ($suggestion['type'] ?? '')),
    ));

    return $this->responseNormalizer->normalize($this->restoreEmbeds($record, $result));
  }

  /**
   * Describes the JSON object the agent answers with.
   */
  private function answerFormat(): string {
    $types = implode(', ', array_keys($this->suggestionManager->getDefinitions()));

    return "# Answer format\n\n"
      . "Answer with one JSON object and nothing else, with these keys:\n"
      . "- score: a number from 0 to 100.\n"
      . "- explanation: why the content gets that score.\n"
      . "- severity: info, warning or critical.\n"
      . "- suggestions: a list, empty when nothing should change. Each item has type (one of: $types), "
      . "target (the field's target attribute, or null), original_value (the exact current text, or null), "
      . "suggested_value (the replacement, or null) and rationale.";
  }

}
