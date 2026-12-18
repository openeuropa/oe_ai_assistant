<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\SchemaBuilder;

use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the language of a draft to the default language of the site.
 *
 * The language is a constant in the schema, so the validation checks it.
 */
#[FieldSchemaBuilder(
  entity_type: 'node',
  field_name: 'langcode',
  requires: Drafting::class,
  weight: 30,
)]
final class LangcodeBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $value = (new PropertyNode())
      ->withType(JsonType::String)
      ->withConst($this->languageManager->getDefaultLanguage()->getId());

    return $field
      ->withItem(static fn (): ItemNode => new ItemNode(['value' => $value], ['value'], 'value'))
      ->withMaxItems(1);
  }

}
