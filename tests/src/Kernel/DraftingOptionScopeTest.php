<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\schema_builder\SchemaBuilderInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the drafting rules run only when the caller passes Drafting.
 */
#[Group('oe_ai_assistant')]
class DraftingOptionScopeTest extends KernelTestBase {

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
   * Tests that a call without options builds the generic schema.
   */
  public function testWithoutDraftingTheSchemaIsGeneric(): void {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get('node', 'oe_news');

    $this->assertArrayHasKey('value', $schema['properties']['langcode']['items']['properties']);
    $this->assertArrayNotHasKey('const', $schema['properties']['langcode']['items']['properties']['value']);
    $this->assertArrayHasKey('uid', $schema['properties']);
  }

  /**
   * Tests that the Drafting option turns the drafting rules on.
   */
  public function testWithDraftingTheSchemaHasConstants(): void {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get('node', 'oe_news', [new Drafting()]);

    $this->assertArrayHasKey('const', $schema['properties']['langcode']['items']['properties']['value']);
    $this->assertArrayNotHasKey('uid', $schema['properties']);
  }

}
