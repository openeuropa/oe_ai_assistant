<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Field;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\oe_ai_assistant\SchemaBuilder\TemplateIndex;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Removes the base fields that an editor does not fill in.
 *
 * Examples are the IDs, the timestamps and the publishing flags.
 */
#[FieldSchemaBuilder(
  id: 'oe_ai_assistant_draftable_fields',
  requires: Drafting::class,
  uses: TemplateIndex::class,
  weight: -50,
)]
final class DraftableFieldsBuilder extends FieldSchemaBuilderBase {

  /**
   * The base fields kept besides the label and the bundle.
   */
  public const PINNED = ['langcode', 'moderation_state'];

  /**
   * The entity type that keeps the fields in PINNED.
   */
  private const PINNED_ENTITY_TYPE = 'node';

  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    // This builder keeps a field that an administrator added.
    if (!$context->fieldDefinition instanceof BaseFieldDefinition) {
      return $field;
    }

    // This builder keeps a base field that the template names.
    $template = $context->option(TemplateIndex::class);
    if ($template !== NULL
      && $template->wants($context->entityTypeId, $context->bundle, $context->fieldDefinition->getName())
    ) {
      return $field;
    }

    $keys = $this->entityTypeManager->getDefinition($context->entityTypeId)->getKeys();
    $kept = array_filter([$keys['label'] ?? NULL, $keys['bundle'] ?? NULL]);
    if ($context->entityTypeId === self::PINNED_ENTITY_TYPE) {
      $kept = array_merge($kept, self::PINNED);
    }

    return in_array($context->fieldDefinition->getName(), $kept, TRUE) ? $field : NULL;
  }

}
