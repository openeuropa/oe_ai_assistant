<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\SchemaBuilder;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Removes the fields that the chosen template does not name.
 */
#[FieldSchemaBuilder(
  requires: [Drafting::class, TemplateIndex::class],
  weight: -40,
)]
final class TemplateFieldsBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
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
