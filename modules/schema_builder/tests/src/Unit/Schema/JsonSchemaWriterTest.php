<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Unit\Schema;

use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\Format;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonSchemaWriter;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests JsonSchemaWriter.
 */
#[Group('schema_builder')]
class JsonSchemaWriterTest extends TestCase {

  /**
   * Tests the output for a bundle with an object item.
   */
  public function testObjectItem(): void {
    $title = (new PropertyNode())
      ->withType(JsonType::String)
      ->withMinLength(1)
      ->withMaxLength(255)
      ->withFormat(Format::Email)
      ->withNotPattern('^\s*$');
    $format = (new PropertyNode())->withConst(NULL);
    $item = new ItemNode(['value' => $title, 'format' => $format], ['value'], 'value');
    $field = (new FieldNode($item))->withMinItems(1)->withMaxItems(2)->withDescription('A title.');
    $bundle = new BundleNode('node', 'page', ['title' => $field, 'body' => new FieldNode(new ItemNode())], ['title']);

    $expected = [
      'type' => 'object',
      'properties' => [
        'title' => [
          'type' => 'array',
          'items' => [
            'type' => 'object',
            'properties' => [
              'value' => [
                'type' => 'string',
                'minLength' => 1,
                'maxLength' => 255,
                'format' => 'email',
                'not' => ['pattern' => '^\s*$'],
              ],
              'format' => ['const' => NULL],
            ],
            'additionalProperties' => FALSE,
            'required' => ['value'],
          ],
          'minItems' => 1,
          'maxItems' => 2,
          'description' => 'A title.',
        ],
        'body' => [
          'type' => 'array',
          'items' => [
            'type' => 'object',
            'properties' => [],
            'additionalProperties' => FALSE,
          ],
        ],
      ],
      'additionalProperties' => FALSE,
      'required' => ['title'],
    ];
    $this->assertEquals($expected, (new JsonSchemaWriter())->write($bundle));
  }

  /**
   * Tests the output for a choice item.
   */
  public function testChoiceItem(): void {
    $page = new BundleNode('node', 'page');
    $item = (new ItemNode(['target_id' => new PropertyNode()], ['target_id']))->withChoices([$page]);
    $bundle = new BundleNode('node', 'article', ['related' => new FieldNode($item)]);

    $expected = [
      'type' => 'object',
      'properties' => [
        'related' => [
          'type' => 'array',
          'items' => [
            'type' => 'object',
            'oneOf' => [
              [
                'type' => 'object',
                'properties' => [],
                'additionalProperties' => FALSE,
              ],
            ],
          ],
        ],
      ],
      'additionalProperties' => FALSE,
    ];
    $this->assertEquals($expected, (new JsonSchemaWriter())->write($bundle));
  }

  /**
   * Tests that FALSE, 0 and an empty enum are written.
   */
  public function testFalsyValuesAreWritten(): void {
    $property = (new PropertyNode())->withConst(FALSE)->withMinimum(0)->withEnum([]);
    $item = new ItemNode(['a' => $property]);
    $bundle = new BundleNode('node', 'page', ['f' => new FieldNode($item)]);
    $written = (new JsonSchemaWriter())->write($bundle);
    $this->assertEquals(['const' => FALSE, 'enum' => [], 'minimum' => 0], $written['properties']['f']['items']['properties']['a']);
  }

}
