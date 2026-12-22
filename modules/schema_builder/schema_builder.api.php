<?php

/**
 * @file
 * Hooks provided by the Schema Builder module.
 */

declare(strict_types=1);

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alters the definitions of the field builders.
 *
 * @param array $definitions
 *   The plugin definitions, keyed by plugin ID.
 */
function hook_schema_builder_field_info_alter(array &$definitions): void {
  unset($definitions['field_description']);
}

/**
 * Alters the definitions of the field item builders.
 *
 * @param array $definitions
 *   The plugin definitions, keyed by plugin ID.
 */
function hook_schema_builder_item_info_alter(array &$definitions): void {
  $definitions['reference']['class'] = 'Drupal\my_module\MyReferenceBuilder';
}

/**
 * Alters the definitions of the property builders.
 *
 * @param array $definitions
 *   The plugin definitions, keyed by plugin ID.
 */
function hook_schema_builder_property_info_alter(array &$definitions): void {
  $definitions['length']['weight'] = 5;
}

/**
 * @} End of "addtogroup hooks".
 */
