<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder;

use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Event\FieldItemSchemaEvent;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\SchemaConflictException;

/**
 * Base class for a builder that changes a field item.
 */
abstract class FieldItemSchemaBuilderBase extends BuilderBase {

  /**
   * Returns the changed item.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when a change conflicts with a value that is already set, or
   *   names a column that does not exist.
   */
  abstract protected function build(ItemContext $context, ItemNode $item): ItemNode;

  /**
   * {@inheritdoc}
   */
  protected static function eventClass(): string {
    return FieldItemSchemaEvent::class;
  }

  /**
   * Calls build() when the attribute matches the context.
   */
  public function onSchema(FieldItemSchemaEvent $event): void {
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
