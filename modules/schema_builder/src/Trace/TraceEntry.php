<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Trace;

/**
 * Describes one run of a builder on a field.
 */
final readonly class TraceEntry {

  /**
   * Constructs a TraceEntry object.
   *
   * @param string $builderId
   *   The plugin ID of the builder.
   * @param float $weight
   *   The weight of the builder.
   * @param string $entityTypeId
   *   The entity type of the field.
   * @param string $bundle
   *   The bundle of the field.
   * @param string $fieldName
   *   The field name.
   * @param array<string, array{old?: mixed, new?: mixed}> $changes
   *   The changes, keyed by the path of the keyword in the field, such as
   *   "items.properties.value.type". An added keyword has no "old" value, and
   *   a removed keyword has no "new" value.
   * @param bool $fieldRemoved
   *   Whether the builder removed the field.
   */
  public function __construct(
    public string $builderId,
    public float $weight,
    public string $entityTypeId,
    public string $bundle,
    public string $fieldName,
    public array $changes = [],
    public bool $fieldRemoved = FALSE,
  ) {}

}
