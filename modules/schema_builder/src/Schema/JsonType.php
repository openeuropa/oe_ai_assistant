<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Lists the JSON Schema types.
 */
enum JsonType: string {

  case String = 'string';
  case Integer = 'integer';
  case Number = 'number';
  case Boolean = 'boolean';
  case Object = 'object';
  case Array = 'array';

}
