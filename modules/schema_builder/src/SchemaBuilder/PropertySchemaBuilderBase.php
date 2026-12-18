<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder;

use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Event\PropertySchemaEvent;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder\Schema\SchemaConflictException;

/**
 * Base class for a builder that changes a column of a field item.
 */
abstract class PropertySchemaBuilderBase extends BuilderBase {

  /**
   * Returns the changed column.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when a change conflicts with a value that is already set, or
   *   names a column that does not exist.
   */
  abstract protected function build(PropertyContext $context, PropertyNode $property): PropertyNode;

  /**
   * {@inheritdoc}
   */
  protected static function eventClass(): string {
    return PropertySchemaEvent::class;
  }

  /**
   * Calls build() when the attribute matches the context.
   */
  public function onSchema(PropertySchemaEvent $event): void {
    $context = $event->getContext();
    if (!static::attribute()->matches($context)) {
      return;
    }

    try {
      $event->setNode($this->build($context, $event->getNode()));
    }
    catch (SchemaConflictException $e) {
      throw $this->failure($e, $context);
    }
  }

}
