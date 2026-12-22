<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Field;

use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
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
  id: 'oe_ai_assistant_langcode',
  entity_type: 'node',
  field_name: 'langcode',
  requires: Drafting::class,
  weight: 30,
)]
final class LangcodeBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    private readonly LanguageManagerInterface $languageManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $value = (new PropertyNode())
      ->withType(JsonType::String)
      ->withConst($this->languageManager->getDefaultLanguage()->getId());

    return $field
      ->withItem(static fn (): ItemNode => new ItemNode(['value' => $value], ['value'], 'value'))
      ->withMaxItems(1);
  }

}
