<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\schema_builder\Context\FieldContext;

/**
 * Contains a node that the builders may change.
 *
 * Each subclass contains the node and the context of one level.
 */
abstract class SchemaEvent extends Event {

  /**
   * Returns the context of the level.
   */
  abstract public function getContext(): FieldContext;

}
