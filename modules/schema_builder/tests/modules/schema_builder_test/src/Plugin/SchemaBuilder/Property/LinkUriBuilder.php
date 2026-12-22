<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\Format;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the format of the "uri" column of a link field, as another module would.
 */
#[PropertySchemaBuilder(
  id: 'schema_builder_test_link_uri',
  field_type: 'link',
  property_name: 'uri',
  weight: 50,
)]
final class LinkUriBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    return $property->withFormat(Format::Uri);
  }

}
