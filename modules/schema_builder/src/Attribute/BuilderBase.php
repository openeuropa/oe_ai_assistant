<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;

/**
 * Defines which fields a builder runs on, and when.
 *
 * Every property left out matches anything, so a builder that declares only
 * a field type runs on that field type wherever it appears.
 */
abstract class BuilderBase extends Plugin {

  /**
   * Constructs a BuilderBase object.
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
   * @param string|array|null $constraint
   *   One constraint name or a list of them, or NULL for any. The builder
   *   runs when the level has at least one of them, so it does not need to
   *   check for the constraint itself.
   * @param string|array|null $requires
   *   One option class or a list of them, or NULL for none. The builder
   *   runs only when the caller passes an object of every class.
   * @param string|array|null $uses
   *   One option class or a list of them, or NULL for none. The builder
   *   reads these options when the caller passes them. It runs without them.
   * @param float $weight
   *   Builders run from the lightest to the heaviest, so the heaviest
   *   changes the node last. Give a builder that matches one bundle a
   *   heavier weight than one that matches every field. Builders with the
   *   same weight run in the order of their IDs.
   */
  public function __construct(
    string $id,
    public readonly ?string $entity_type = NULL,
    public readonly ?string $bundle = NULL,
    public readonly ?string $field_name = NULL,
    public readonly string|array|null $field_type = NULL,
    public readonly string|array|null $constraint = NULL,
    public readonly string|array|null $requires = NULL,
    public readonly string|array|null $uses = NULL,
    public readonly float $weight = 0,
  ) {
    parent::__construct($id);
  }

}
