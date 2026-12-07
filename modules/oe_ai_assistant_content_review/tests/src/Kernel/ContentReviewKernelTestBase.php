<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant_content_review\Kernel;

use Drupal\ai_content_review\Entity\ReviewRule;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\Tests\oe_ai_assistant\Kernel\AiEditorialSessionKernelTestBase;

/**
 * Sets up content review with the mock AI provider behind the review agent.
 */
abstract class ContentReviewKernelTestBase extends AiEditorialSessionKernelTestBase {

  /**
   * The answer the review agent gives unless a test says otherwise.
   */
  protected const ANSWER = [
    'score' => 80,
    'explanation' => 'Fine.',
    'severity' => 'info',
    'suggestions' => [
      [
        'type' => 'text_replace',
        'target' => 'title',
        'original_value' => 'A news title',
        'suggested_value' => 'A clearer news title',
        'rationale' => 'Clearer.',
      ],
    ],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->enableModules([
      'entity',
      'ai_content_review',
      'oe_ai_assistant_test',
      'oe_ai_assistant_content_review',
    ]);
    $this->installEntitySchema('review_record');
    $this->installEntitySchema('suggestion');
    $this->installConfig(['ai_content_review']);
    $this->container->get('entity.bundle_plugin_installer')->installBundles(
      $this->container->get('entity_type.manager')->getDefinition('review_record'),
      ['ai_content_review'],
    );
    $this->config('ai.settings')
      ->set('default_providers', ['chat' => ['provider_id' => 'mock_ai', 'model_id' => 'mock-model']])
      ->save();
    MockAiProvider::reset();
    $this->container->get('current_user')->setAccount($this->createUser(['run reviews', 'access content']));
  }

  /**
   * Creates a rule on news items whose one criterion runs the given agent.
   */
  protected function createRule(string $agentId = 'content_review', string $id = 'news_review'): void {
    ReviewRule::create([
      'id' => $id,
      'label' => 'News review',
      'record_type' => 'internal',
      'entity_type' => 'node',
      'bundles' => ['oe_news'],
      'criteria' => [
        [
          'plugin_id' => 'neuron_agent',
          'label' => 'Tone',
          'configuration' => [
            'agent_id' => $agentId,
            'prompt_template' => 'Check the tone.',
            'example_groups' => [],
          ],
        ],
      ],
    ])->save();
  }

}
