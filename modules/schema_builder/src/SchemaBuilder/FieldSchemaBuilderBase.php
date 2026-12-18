<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder;

use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Event\FieldSchemaEvent;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\SchemaConflictException;

/**
 * Base class for a builder that changes a field.
 */
abstract class FieldSchemaBuilderBase extends BuilderBase {

  /**
   * Returns the changed field.
   *
   * @return \Drupal\schema_builder\Schema\FieldNode|null
   *   The field, or NULL to remove the field from the bundle.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when a change conflicts with a value that is already set, or
   *   names a column that does not exist.
   */
  abstract protected function build(FieldContext $context, FieldNode $field): ?FieldNode;

  /**
   * {@inheritdoc}
   */
  protected static function eventClass(): string {
    return FieldSchemaEvent::class;
  }

  /**
   * Calls build() when the attribute matches the context.
   */
  public function onSchema(FieldSchemaEvent $event): void {
    $context = $event->getContext();
    if (!static::attribute()->matches($context)) {
      return;
    }

    try {
      $field = $this->build($context, $event->getNode());
    }
    catch (SchemaConflictException $e) {
      throw $this->failure($e, $context);
    }

    if ($field === NULL) {
      $event->skip();
      return;
    }

    $event->setNode($field);
  }

}
