<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Describes one bundle of an entity type.
 */
final readonly class BundleNode {

  /**
   * Class constructor.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string $bundle
   *   The bundle machine name.
   * @param array<string, \Drupal\schema_builder\Schema\FieldNode> $fields
   *   The fields, keyed by field name.
   * @param list<string> $required
   *   The names of the required fields.
   */
  public function __construct(
    public string $entityTypeId,
    public string $bundle,
    public array $fields = [],
    public array $required = [],
  ) {}

}
