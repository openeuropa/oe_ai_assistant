<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Field;

use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the moderation state of a draft to the default state of the workflow.
 */
#[FieldSchemaBuilder(
  id: 'oe_ai_assistant_moderation_state',
  entity_type: 'node',
  field_name: 'moderation_state',
  requires: Drafting::class,
  weight: 30,
)]
final class ModerationStateBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    private readonly ModerationInformationInterface $moderationInformation,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $workflow = $this->moderationInformation->getWorkflowForEntityTypeAndBundle(
      $context->entityTypeId,
      $context->bundle,
    );

    // A bundle without a workflow has no state to set. The field is removed.
    if ($workflow === NULL) {
      return NULL;
    }

    // getInitialState() needs an entity. A draft is always new, so the
    // default state of the workflow is used.
    $value = (new PropertyNode())
      ->withType(JsonType::String)
      ->withConst($workflow->getTypePlugin()->getConfiguration()['default_moderation_state'] ?? 'draft');

    return $field
      ->withItem(static fn (): ItemNode => new ItemNode(['value' => $value], ['value'], 'value'))
      ->withMaxItems(1);
  }

}
