<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Attribute;

/**
 * Marks a class that builds part of the schema of one property.
 */
#[\Attribute(
  \Attribute::TARGET_CLASS,
)]
final class PropertySchemaBuilder extends BuilderBase {

  /**
   * Constructs a PropertySchemaBuilder object.
   *
   * @param string $id
   *   The plugin ID.
   * @param string|null $entity_type
   *   The entity type to match, or NULL for any.
   * @param string|null $bundle
   *   The bundle to match, or NULL for any.
   * @param string|null $field_name
   *   The field machine name to match, or NULL for any.
   * @param string|array|null $field_type
   *   One field type or a list of them, or NULL for any.
   * @param string|null $property_name
   *   The property name to match, such as "value", or NULL for any.
   * @param string|array|null $data_type
   *   One typed-data type or a list of them, or NULL for any. A data type
   *   matches every field type that uses it, so you do not have to list the
   *   field types.
   * @param string|array|null $constraint
   *   One constraint name or a list of them, or NULL for any.
   * @param string|array|null $requires
   *   One option class or a list of them, or NULL for none. See
   *   BuilderBase.
   * @param string|array|null $uses
   *   One option class or a list of them, or NULL for none. See
   *   BuilderBase.
   * @param float $weight
   *   Builders run from the lightest to the heaviest, so the heaviest
   *   changes the node last.
   */
  public function __construct(
    string $id,
    ?string $entity_type = NULL,
    ?string $bundle = NULL,
    ?string $field_name = NULL,
    string|array|null $field_type = NULL,
    public readonly ?string $property_name = NULL,
    public readonly string|array|null $data_type = NULL,
    string|array|null $constraint = NULL,
    string|array|null $requires = NULL,
    string|array|null $uses = NULL,
    float $weight = 0,
  ) {
    parent::__construct($id, $entity_type, $bundle, $field_name, $field_type, $constraint, $requires, $uses, $weight);
  }

}
