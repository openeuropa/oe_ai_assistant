<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Lists the JSON Schema formats that the module uses.
 */
enum Format: string {

  case Email = 'email';
  case Uuid = 'uuid';
  case Hostname = 'hostname';
  case Date = 'date';
  case DateTime = 'date-time';
  case Uri = 'uri';

}
