<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder;

use Drupal\schema_builder\Attribute\BuilderBase as BuilderAttribute;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\SchemaConflictException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Subscribes a builder to the schema event of its level.
 *
 * The base class of each level contains the listener and passes the context
 * and the node of that level to build().
 */
abstract class BuilderBase implements EventSubscriberInterface {

  /**
   * The attribute of each builder class, read once per class.
   */
  private static array $attributes = [];

  /**
   * Wraps an exception of a node with the place where it happened.
   *
   * An exception that already has a place is returned unchanged.
   */
  protected function failure(SchemaConflictException $previous, FieldContext $context): SchemaConflictException {
    if ($previous->getPrevious() instanceof SchemaConflictException) {
      return $previous;
    }

    $place = sprintf('entity type "%s", bundle "%s", field "%s"', $context->entityTypeId, $context->bundle, $context->fieldDefinition->getName());
    if ($context instanceof PropertyContext) {
      $place .= sprintf(', column "%s"', $context->propertyName);
    }

    return new SchemaConflictException(sprintf('%s failed for %s: %s', static::class, $place, $previous->getMessage()), 0, $previous);
  }

  /**
   * Returns the event class the builder subscribes to.
   */
  abstract protected static function eventClass(): string;

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // The dispatcher runs the highest priority first. A builder with a
    // higher weight must run later, so the scaled weight is negated. The
    // scale keeps three decimal places of the weight.
    $priority = (int) round(static::attribute()->weight * -1000);

    return [static::eventClass() => ['onSchema', $priority]];
  }

  /**
   * Returns the option classes the builder declares in "requires" and "uses".
   *
   * @return list<string>
   *   The class names, without duplicates.
   *
   * @internal
   */
  public static function optionClasses(): array {
    return static::attribute()->optionClasses();
  }

  /**
   * Returns the attribute of the builder class.
   */
  protected static function attribute(): BuilderAttribute {
    if (!isset(self::$attributes[static::class])) {
      $attributes = (new \ReflectionClass(static::class))
        ->getAttributes(BuilderAttribute::class, \ReflectionAttribute::IS_INSTANCEOF);

      if ($attributes === []) {
        throw new \LogicException(sprintf('%s has no schema builder attribute.', static::class));
      }
      self::$attributes[static::class] = $attributes[0]->newInstance();
    }

    return self::$attributes[static::class];
  }

}
