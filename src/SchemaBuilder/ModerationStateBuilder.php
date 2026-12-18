<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\SchemaBuilder;

use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the moderation state of a draft to the default state of the workflow.
 */
#[FieldSchemaBuilder(
  entity_type: 'node',
  field_name: 'moderation_state',
  weight: 30,
)]
final class ModerationStateBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    private readonly ModerationInformationInterface $moderationInformation,
  ) {}

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $workflow = $this->moderationInformation->getWorkflowForEntityTypeAndBundle(
      $context->entityTypeId,
      $context->bundle,
    );

    // The field exists on a bundle that no workflow covers. That bundle has
    // no state to set, so the field is removed.
    if ($workflow === NULL) {
      return NULL;
    }

    // getInitialState() needs an entity and throws without one. A draft is
    // always new, so the configured default state is the right value.
    $value = (new PropertyNode())
      ->withType(JsonType::String)
      ->withConst($workflow->getTypePlugin()->getConfiguration()['default_moderation_state'] ?? 'draft');

    return $field
      ->withItem(static fn (): ItemNode => new ItemNode(['value' => $value], ['value'], 'value'))
      ->withMaxItems(1);
  }

}
