<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the JSON Schema SchemaBuilder builds for a bundle.
 */
#[Group('schema_builder')]
class SchemaBuilderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'serialization',
    'datetime',
    'entity_reference_revisions',
    'paragraphs',
    'file',
    'image',
    'link',
    'taxonomy',
    'inline_entity_form',
    'content_moderation',
    'workflows',
    'options',
    'key',
    'ai',
    'ai_neuron',
    'oe_ai_assistant',
    'state_machine',
    'document_loader',
    'document_loader_tika',
    'oe_ai_assistant_test',
    'schema_builder',
    'schema_builder_test',
  ];

  /**
   * The configured fields of oe_news, in the order the assertion expects them.
   */
  private const FIELDS = [
    'title',
    'field_body',
    'field_news_type',
    'field_publication_date',
  ];

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('content_moderation_state');
    $this->installEntitySchema('file');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['system', 'field', 'filter', 'node', 'oe_ai_assistant_test']);
  }

  /**
   * Tests the schema of the configured fields of oe_news.
   *
   * The test contains the full expected schema, so you can read its structure
   * here. It does not include the base fields of a node, which would add two
   * dozen more properties and test none of the rules.
   */
  public function testSchemaOfTheConfiguredFields(): void {
    $expected = <<<'JSON'
    {
        "type": "object",
        "properties": {
            "title": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "value": {
                            "type": "string",
                            "maxLength": 255
                        }
                    },
                    "additionalProperties": false,
                    "required": [
                        "value"
                    ]
                },
                "maxItems": 1,
                "minItems": 1,
                "description": "Title"
            },
            "field_body": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "value": {
                            "type": "string"
                        },
                        "summary": {
                            "type": "string"
                        },
                        "format": {
                            "type": "string"
                        }
                    },
                    "additionalProperties": false,
                    "required": [
                        "value"
                    ]
                },
                "maxItems": 1,
                "description": "Body"
            },
            "field_news_type": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "value": {
                            "type": "string",
                            "maxLength": 255,
                            "enum": [
                                "press_release",
                                "announcement",
                                "update"
                            ]
                        }
                    },
                    "additionalProperties": false,
                    "required": [
                        "value"
                    ]
                },
                "maxItems": 1,
                "description": "News type"
            },
            "field_publication_date": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "value": {
                            "type": "string",
                            "format": "date"
                        }
                    },
                    "additionalProperties": false,
                    "required": [
                        "value"
                    ]
                },
                "maxItems": 1,
                "description": "Publication date"
            }
        },
        "additionalProperties": false,
        "required": [
            "type",
            "title"
        ]
    }
    JSON;

    $schema = $this->container->get('Drupal\schema_builder\SchemaBuilderInterface')->get('node', 'oe_news');

    $properties = [];
    foreach (self::FIELDS as $name) {
      $properties[$name] = $schema['properties'][$name];
    }

    $actual = [
      'type' => $schema['type'],
      'properties' => $properties,
      'additionalProperties' => $schema['additionalProperties'],
      'required' => $schema['required'],
    ];

    // The order of the keys in an object does not matter.
    $this->assertEquals(json_decode($expected, TRUE), $actual);
  }

  /**
   * Returns the schema of the oe_news bundle.
   *
   * @return array
   *   The JSON Schema.
   */
  private function schema(): array {
    return $this->container->get('Drupal\schema_builder\SchemaBuilderInterface')->get('node', 'oe_news');
  }

  /**
   * Tests that an email field is described with the email format.
   *
   * The email data type has an Email constraint, so this tests a schema
   * keyword that comes from a constraint on the property definition.
   */
  public function testEmailFieldFormat(): void {
    $this->createField('field_author_mail', 'email', 'Author mail');

    $schema = $this->schema();

    $this->assertSame(
      'email',
      $schema['properties']['field_author_mail']['items']['properties']['value']['format'],
    );
  }

  /**
   * Tests that a module can add a keyword that SchemaBuilder does not set.
   *
   * The schema_builder_test module has a property builder that sets the format
   * of the uri property of a link field. Nothing in schema_builder mentions
   * link fields.
   */
  public function testModuleAddsItsOwnKeyword(): void {
    $this->createField('field_source', 'link', 'Source');

    $schema = $this->schema();

    $this->assertSame(
      'uri',
      $schema['properties']['field_source']['items']['properties']['uri']['format'],
    );
  }

  /**
   * Creates a field on the oe_news bundle.
   *
   * @param string $name
   *   The field machine name.
   * @param string $type
   *   The field type.
   * @param string $label
   *   The field label.
   * @param array $settings
   *   The field settings.
   */
  private function createField(string $name, string $type, string $label, array $settings = []): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => $type,
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => 'oe_news',
      'label' => $label,
      'settings' => $settings,
    ])->save();
  }

  /**
   * Tests that the min and max of a numeric field are in the schema.
   *
   * NumericItemBase declares its Range in a ComplexData constraint on the
   * field item, so the property definition does not contain it.
   */
  public function testNumericFieldBounds(): void {
    $this->createField('field_rating', 'integer', 'Rating', ['min' => 1, 'max' => 5]);

    $schema = $this->container->get('Drupal\schema_builder\SchemaBuilderInterface')->get('node', 'oe_news');

    $this->assertSame([
      'type' => 'integer',
      'minimum' => 1,
      'maximum' => 5,
    ], $schema['properties']['field_rating']['items']['properties']['value']);
  }

}
