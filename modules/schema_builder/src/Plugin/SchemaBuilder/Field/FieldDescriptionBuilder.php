<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Field;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Sets the description of the field from its description or its label.
 */
#[FieldSchemaBuilder(
  id: 'field_description',
  weight: 0,
)]
final class FieldDescriptionBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $description = (string) ($context->fieldDefinition->getDescription()
      ?: $context->fieldDefinition->getLabel());

    return $description === '' ? $field : $field->withDescription($description);
  }

}
