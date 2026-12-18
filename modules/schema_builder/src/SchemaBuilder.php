<?php

declare(strict_types=1);

namespace Drupal\schema_builder;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\Core\Validation\Plugin\Validation\Constraint\ComplexDataConstraint;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Event\FieldItemSchemaEvent;
use Drupal\schema_builder\Event\FieldSchemaEvent;
use Drupal\schema_builder\Event\PropertySchemaEvent;
use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonSchemaWriter;
use Drupal\schema_builder\Schema\PropertyNode;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Walks an entity bundle and fires one event for each field, item and column.
 *
 * The builders subscribed to the events change the nodes. The walker creates
 * the first nodes, and the writer turns the finished bundle into JSON Schema.
 */
final class SchemaBuilder implements SchemaBuilderInterface {

  /**
   * The bundles being walked, keyed by entity type ID and bundle.
   */
  private array $walking = [];

  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly TypedDataManagerInterface $typedDataManager,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly JsonSchemaWriter $writer = new JsonSchemaWriter(),
  ) {}

  /**
   * {@inheritdoc}
   */
  public function get(string $entityTypeId, string $bundle, array $parameters = []): array {
    $node = $this->bundle($entityTypeId, $bundle, $parameters);

    return $node === NULL ? [] : $this->writer->write($node);
  }

  /**
   * {@inheritdoc}
   */
  public function bundle(string $entityTypeId, string $bundle, array $parameters = []): ?BundleNode {
    // A bundle that refers to itself would walk without end.
    $key = $entityTypeId . ':' . $bundle;
    if (isset($this->walking[$key])) {
      return NULL;
    }
    $this->walking[$key] = TRUE;

    try {
      return $this->walk($entityTypeId, $bundle, $parameters);
    }
    finally {
      unset($this->walking[$key]);
    }
  }

  /**
   * Builds the fields of one bundle.
   */
  private function walk(string $entityTypeId, string $bundle, array $parameters): BundleNode {
    $fields = [];
    $required = [];

    foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
      $context = new FieldContext(
        $entityTypeId,
        $bundle,
        $definition,
        $this->options($definition->getConstraints()),
        $parameters,
      );
      $field = $this->field($context);
      if ($field === NULL) {
        continue;
      }
      $fields[$name] = $field;

      // A field with a minimum of one item must be present, even when
      // Drupal does not require it.
      if ($definition->isRequired() || ($field->minItems ?? 0) >= 1) {
        $required[] = $name;
      }
    }

    return new BundleNode($entityTypeId, $bundle, $fields, $required);
  }

  /**
   * Builds one field.
   *
   * @return \Drupal\schema_builder\Schema\FieldNode|null
   *   The node, or NULL when a builder removed the field.
   */
  private function field(FieldContext $context): ?FieldNode {
    $event = new FieldSchemaEvent($context, new FieldNode($this->item($context)));
    $this->eventDispatcher->dispatch($event);

    return $event->isSkipped() ? NULL : $event->getNode();
  }

  /**
   * Builds the item of one field.
   */
  private function item(FieldContext $context): ItemNode {
    $itemDefinition = $context->fieldDefinition->getItemDefinition();
    $constraints = $this->itemConstraints($context->fieldDefinition);
    $properties = [];

    foreach ($itemDefinition->getPropertyDefinitions() as $name => $definition) {
      $properties[$name] = $this->property(new PropertyContext(
        $context->entityTypeId,
        $context->bundle,
        $context->fieldDefinition,
        $name,
        $definition,
        $this->options($definition->getConstraints() + ($constraints[$name] ?? [])),
        $context->parameters,
      ));
    }

    $mainProperty = $context->fieldDefinition->getFieldStorageDefinition()->getMainPropertyName();
    $event = new FieldItemSchemaEvent(
      new ItemContext(
        $context->entityTypeId,
        $context->bundle,
        $context->fieldDefinition,
        $this->options($itemDefinition->getConstraints()),
        $context->parameters,
      ),
      new ItemNode($properties, [], $mainProperty),
    );
    $this->eventDispatcher->dispatch($event);

    return $event->getNode();
  }

  /**
   * Builds one column.
   */
  private function property(PropertyContext $context): PropertyNode {
    $event = new PropertySchemaEvent($context, new PropertyNode());
    $this->eventDispatcher->dispatch($event);

    return $event->getNode();
  }

  /**
   * Collects the constraints that a field item sets on its own columns.
   *
   * A field type such as StringItem declares them in a ComplexData constraint
   * on the item. The property definitions do not contain them.
   */
  private function itemConstraints(FieldDefinitionInterface $definition): array {
    $item = $this->typedDataManager->createInstance('field_item:' . $definition->getType(), [
      'data_definition' => $definition->getItemDefinition(),
      'name' => NULL,
      'parent' => NULL,
    ]);

    $byProperty = [];
    foreach ($item->getConstraints() as $constraint) {
      if (!$constraint instanceof ComplexDataConstraint) {
        continue;
      }
      foreach ($constraint->properties as $name => $constraints) {
        foreach ($constraints as $constraintName => $options) {
          // NumericItemBase adds one Range for each bound. Only the options
          // that are set are kept, so that the two Range constraints merge.
          $options = array_filter(
            get_object_vars($options),
            static fn ($value) => $value !== NULL,
          );
          $byProperty[$name][$constraintName] = $options + ($byProperty[$name][$constraintName] ?? []);
        }
      }
    }

    return $byProperty;
  }

  /**
   * Reduces a constraint list to option arrays keyed by name.
   *
   * A constraint without options becomes an empty array. A missing
   * constraint stays absent, so that getConstraint() can tell them apart.
   */
  private function options(array $constraints): array {
    return array_map(
      static fn ($options) => is_array($options) ? $options : [],
      $constraints,
    );
  }

}
