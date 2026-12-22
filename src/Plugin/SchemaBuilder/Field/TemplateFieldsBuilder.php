<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Field;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\oe_ai_assistant\SchemaBuilder\TemplateIndex;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Removes the fields that the chosen template does not name.
 */
#[FieldSchemaBuilder(
  id: 'oe_ai_assistant_template_fields',
  requires: [Drafting::class, TemplateIndex::class],
  weight: -40,
)]
final class TemplateFieldsBuilder extends FieldSchemaBuilderBase {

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
    $template = $context->option(TemplateIndex::class);

    // A template can name a reference field and none of the fields of its
    // paragraph types. This builder then leaves the fields of those bundles
    // unchanged.
    if (!$template->covers($context->entityTypeId, $context->bundle)) {
      return $field;
    }

    // This builder keeps the bundle field and the PINNED fields. Other
    // builders set a constant on them.
    $bundleKey = $this->entityTypeManager
      ->getDefinition($context->entityTypeId)
      ->getKey('bundle');
    $pinned = array_merge([$bundleKey], DraftableFieldsBuilder::PINNED);
    if (in_array($context->fieldDefinition->getName(), $pinned, TRUE)) {
      return $field;
    }

    return $template->wants($context->entityTypeId, $context->bundle, $context->fieldDefinition->getName())
      ? $field
      : NULL;
  }

}
