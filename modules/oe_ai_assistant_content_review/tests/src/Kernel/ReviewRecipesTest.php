<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant_content_review\Kernel;

use Drupal\ai_content_review\Entity\ReviewRecordInterface;
use Drupal\ai_content_review\Entity\ReviewRule;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\node\Entity\Node;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockAiProvider;
use Drupal\oe_ai_assistant_test\Plugin\AiProvider\MockResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the review recipes the submodule ships.
 */
#[Group('oe_ai_assistant_content_review')]
final class ReviewRecipesTest extends ContentReviewKernelTestBase {

  /**
   * The recipes, with their rule and a line of the guidelines each must hold.
   */
  public static function recipes(): array {
    return [
      'accessibility' => ['oe_ai_assistant_content_review_accessibility', 'accessibility', 'WCAG 2.1 level AA'],
      'seo' => ['oe_ai_assistant_content_review_seo', 'seo', 'about 30-60 characters'],
    ];
  }

  /**
   * Tests that a recipe adds a rule the review agent runs on every news item.
   */
  #[DataProvider('recipes')]
  public function testRecipeAddsReview(string $recipe, string $ruleId, string $guideline): void {
    $this->applyRecipe($recipe);

    $rule = ReviewRule::load($ruleId);
    $this->assertNotNull($rule);
    $this->assertTrue($rule->status());
    $this->assertSame('node', $rule->get('entity_type'));
    $this->assertSame([], $rule->get('bundles'), 'The rule applies to every content type.');
    $this->assertFalse($rule->get('schedule_enabled'));
    $criterion = $rule->getCriteria()[0];
    $this->assertSame('neuron_agent', $criterion['plugin_id']);
    $this->assertSame('content_review', $criterion['configuration']['agent_id']);
    $this->assertStringContainsString($guideline, $criterion['configuration']['prompt_template']);
    $this->assertNotEmpty($criterion['configuration']['example_groups']);

    $node = Node::create(['type' => 'oe_news', 'title' => 'A news title']);
    $node->save();
    MockAiProvider::enqueue(new MockResponse((string) json_encode(self::ANSWER)));
    $records = $this->container->get('ai_content_review.orchestrator')->runForSubject($node);

    $this->assertCount(1, $records);
    $this->assertSame(ReviewRecordInterface::STATUS_COMPLETE, reset($records)->getStatus());
    $prompt = MockAiProvider::getCallLog()[0]['messages'][0]['text'];
    $this->assertStringContainsString($guideline, $prompt);
    $this->assertStringContainsString($criterion['configuration']['example_groups'][0]['examples'][0]['explanation'], $prompt);
  }

  /**
   * Tests that uninstalling the submodule removes the rule it ran.
   */
  #[DataProvider('recipes')]
  public function testUninstallRemovesRule(string $recipe, string $ruleId): void {
    $this->applyRecipe($recipe);
    // Uninstalling a module clears its user data.
    $this->installSchema('user', ['users_data']);

    $this->container->get('module_installer')->uninstall(['oe_ai_assistant_content_review']);

    $this->assertNull(ReviewRule::load($ruleId));
  }

  /**
   * Applies one of the submodule's recipes.
   */
  private function applyRecipe(string $name): void {
    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname(__DIR__, 3) . '/recipes/' . $name));
  }

}
