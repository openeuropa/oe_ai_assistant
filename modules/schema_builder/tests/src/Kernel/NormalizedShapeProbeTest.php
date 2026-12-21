<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests whether a normalized entity can replace the field definitions.
 *
 * A schema generator could read the array that the core serializer makes from
 * an entity, instead of the field definitions. The two tests below use the
 * same bundle and assert what each source contains.
 */
#[Group('schema_builder')]
class NormalizedShapeProbeTest extends KernelTestBase {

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
  ];

  /**
   * {@inheritdoc}
   */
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
   * Tests what the normalized array of a populated node contains.
   *
   * A normalized entity is one sample of the data, so we only see the values
   * of the fields that are filled in. The next test shows what the field
   * definitions add to that.
   */
  public function testNormalizedEntityContainsValuesOnly(): void {
    $node = Node::create([
      'type' => 'oe_news',
      'title' => 'Probe title',
      'field_teaser' => 'Probe teaser.',
      'field_news_type' => 'announcement',
    ]);

    $normalized = $this->container->get('serializer')->normalize($node, 'json');

    // The values have the structure that deserialize() accepts.
    $this->assertSame([['value' => 'Probe title']], $normalized['title']);
    $this->assertSame([['value' => 'announcement']], $normalized['field_news_type']);

    // Once normalized, a list field looks like any other string field. The
    // three allowed values aren't in there, so we can't build an enum.
    $this->assertSame(
      array_keys($normalized['field_news_type'][0]),
      array_keys($normalized['field_teaser'][0]),
    );

    // An empty field normalizes to an empty array, so we learn nothing about
    // the structure of its items.
    $this->assertSame([], $normalized['field_contacts']);
  }

  /**
   * Tests the constraints in the field definitions of the same bundle.
   *
   * Each of them decides whether a value is valid, and the normalized array
   * in the test above contains none of them.
   */
  public function testFieldDefinitionsContainTheConstraints(): void {
    $definitions = $this->container->get('entity_field.manager')
      ->getFieldDefinitions('node', 'oe_news');

    // The definitions contain maxLength, and which fields are required.
    $this->assertSame(255, $definitions['title']->getFieldStorageDefinition()->getSetting('max_length'));
    $this->assertTrue($definitions['title']->isRequired());
    $this->assertFalse($definitions['field_teaser']->isRequired());

    // The enum comes from the allowed values on the storage definition.
    $this->assertSame(
      ['press_release', 'announcement', 'update'],
      array_keys($definitions['field_news_type']->getFieldStorageDefinition()->getSetting('allowed_values')),
    );

    // The cardinality is the source of maxItems, and -1 means unlimited.
    $this->assertSame(1, $definitions['title']->getFieldStorageDefinition()->getCardinality());
    $this->assertSame(-1, $definitions['field_contacts']->getFieldStorageDefinition()->getCardinality());

    // A reference has a target type and target bundles, which a nested schema
    // would describe.
    $this->assertSame('node', $definitions['field_contacts']->getFieldStorageDefinition()->getSetting('target_type'));
    $this->assertSame(
      ['oe_contact' => 'oe_contact'],
      $definitions['field_contacts']->getSetting('handler_settings')['target_bundles'],
    );
  }

}
