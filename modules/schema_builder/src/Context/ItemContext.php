<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Context;

/**
 * Contains the field an item belongs to and the constraints of the item.
 *
 * The constraints come from the item definition, such as the AllowedValues
 * constraint with the bundles that a reference accepts. They are not the
 * constraints of the field itself.
 */
final class ItemContext extends FieldContext {}
