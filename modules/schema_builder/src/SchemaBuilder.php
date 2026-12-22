<?php

declare(strict_types=1);

namespace Drupal\schema_builder;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\Core\Validation\Plugin\Validation\Constraint\ComplexDataConstraint;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Context\Options;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\FieldItemSchemaBuilderManager;
use Drupal\schema_builder\Plugin\FieldSchemaBuilderManager;
use Drupal\schema_builder\Plugin\PropertySchemaBuilderManager;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderInterface;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderInterface;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderInterface;
use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonSchemaWriter;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder\Schema\SchemaConflictException;
use Drupal\schema_builder\Trace\SchemaTrace;

/**
 * Walks an entity bundle and runs the builders on each field, item and column.
 */
final class SchemaBuilder implements SchemaBuilderInterface {

  /**
   * The bundles being walked, keyed by entity type ID and bundle.
   */
  private array $walking = [];

  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly TypedDataManagerInterface $typedDataManager,
    private readonly FieldSchemaBuilderManager $fieldBuilders,
    private readonly FieldItemSchemaBuilderManager $itemBuilders,
    private readonly PropertySchemaBuilderManager $propertyBuilders,
    private readonly JsonSchemaWriter $writer = new JsonSchemaWriter(),
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function get(string $entityTypeId, string $bundle, array $options = []): array {
    $node = $this->bundle($entityTypeId, $bundle, Options::fromList($options));

    return $node === NULL ? [] : $this->writer->write($node);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function bundle(string $entityTypeId, string $bundle, Options $options): ?BundleNode {
    $this->assertDeclared($options);

    // A bundle that refers to itself would cause an endless loop.
    $key = $entityTypeId . ':' . $bundle;
    if (isset($this->walking[$key])) {
      return NULL;
    }
    $this->walking[$key] = TRUE;

    try {
      return $this->walk($entityTypeId, $bundle, $options);
    }
    finally {
      unset($this->walking[$key]);
    }
  }

  /**
   * Throws when an option object has a class that no builder declares.
   *
   * @param \Drupal\schema_builder\Context\Options $options
   *   The options to check.
   *
   * @throws \InvalidArgumentException
   */
  private function assertDeclared(Options $options): void {
    $declared = array_merge(
      $this->fieldBuilders->getOptionClasses(),
      $this->itemBuilders->getOptionClasses(),
      $this->propertyBuilders->getOptionClasses(),
      [SchemaTrace::class],
    );

    foreach ($options->classes() as $class) {
      if (!in_array($class, $declared, TRUE)) {
        throw new \InvalidArgumentException(sprintf('No schema builder declares the option %s.', $class));
      }
    }
  }

  /**
   * Builds the fields of one bundle.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string $bundle
   *   The bundle machine name.
   * @param \Drupal\schema_builder\Context\Options $options
   *   The options of the caller.
   *
   * @return \Drupal\schema_builder\Schema\BundleNode
   *   The node of the bundle.
   */
  private function walk(string $entityTypeId, string $bundle, Options $options): BundleNode {
    $fields = [];
    $required = [];

    foreach ($this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle) as $name => $definition) {
      $context = new FieldContext(
        $entityTypeId,
        $bundle,
        $definition,
        $this->constraintOptions($definition->getConstraints()),
        $options,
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
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context of the field.
   *
   * @return \Drupal\schema_builder\Schema\FieldNode|null
   *   The node, or NULL when a builder removed the field.
   */
  private function field(FieldContext $context): ?FieldNode {
    $field = new FieldNode($this->item($context));
    foreach ($this->fieldBuilders->getBuilders($context) as $builder) {
      $field = $this->run($builder, $context, $field);
      if ($field === NULL) {
        return NULL;
      }
    }

    return $field;
  }

  /**
   * Builds the item of one field.
   *
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context of the field.
   *
   * @return \Drupal\schema_builder\Schema\ItemNode
   *   The node of the item.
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
        $this->constraintOptions($definition->getConstraints() + ($constraints[$name] ?? [])),
        $context->options,
      ));
    }

    $mainProperty = $context->fieldDefinition->getFieldStorageDefinition()->getMainPropertyName();
    $item = new ItemNode($properties, [], $mainProperty);
    $itemContext = new ItemContext(
      $context->entityTypeId,
      $context->bundle,
      $context->fieldDefinition,
      $this->constraintOptions($itemDefinition->getConstraints()),
      $context->options,
    );
    foreach ($this->itemBuilders->getBuilders($itemContext) as $builder) {
      $item = $this->run($builder, $itemContext, $item);
    }

    return $item;
  }

  /**
   * Builds one column.
   *
   * @param \Drupal\schema_builder\Context\PropertyContext $context
   *   The context of the column.
   *
   * @return \Drupal\schema_builder\Schema\PropertyNode
   *   The node of the column.
   */
  private function property(PropertyContext $context): PropertyNode {
    $property = new PropertyNode();
    foreach ($this->propertyBuilders->getBuilders($context) as $builder) {
      $property = $this->run($builder, $context, $property);
    }

    return $property;
  }

  /**
   * Runs one builder, and adds the builder and the field to a conflict error.
   *
   * @param \Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderInterface|\Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderInterface|\Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderInterface $builder
   *   The builder.
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context of the level.
   * @param \Drupal\schema_builder\Schema\FieldNode|\Drupal\schema_builder\Schema\ItemNode|\Drupal\schema_builder\Schema\PropertyNode $node
   *   The node of the level.
   *
   * @return \Drupal\schema_builder\Schema\FieldNode|\Drupal\schema_builder\Schema\ItemNode|\Drupal\schema_builder\Schema\PropertyNode|null
   *   The changed node, or NULL when the builder removed the field.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   */
  private function run(
    FieldSchemaBuilderInterface|FieldItemSchemaBuilderInterface|PropertySchemaBuilderInterface $builder,
    FieldContext $context,
    FieldNode|ItemNode|PropertyNode $node,
  ): FieldNode|ItemNode|PropertyNode|null {
    try {
      $changed = $builder->build($context, $node);
      $context->option(SchemaTrace::class)?->record($builder, $context, $node, $changed);

      return $changed;
    }
    catch (SchemaConflictException $e) {
      // An error from a referenced bundle already names its builder and field.
      if ($e->getPrevious() instanceof SchemaConflictException) {
        throw $e;
      }

      $place = sprintf('entity type "%s", bundle "%s", field "%s"', $context->entityTypeId, $context->bundle, $context->fieldDefinition->getName());
      if ($context instanceof PropertyContext) {
        $place .= sprintf(', column "%s"', $context->propertyName);
      }
      throw new SchemaConflictException(sprintf('%s failed for %s: %s', $builder::class, $place, $e->getMessage()), 0, $e);
    }
  }

  /**
   * Collects the constraints that a field item sets on its own columns.
   *
   * A field type such as StringItem declares them in a ComplexData constraint
   * on the item. The property definitions do not contain them.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The field definition.
   *
   * @return array<string, array<string, array>>
   *   The constraint options, keyed by column name and constraint name.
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
   * Returns the options of each constraint, keyed by constraint name.
   *
   * A constraint without options becomes an empty array. A missing
   * constraint stays absent, so that getConstraint() can tell them apart.
   *
   * @param array $constraints
   *   The constraints, keyed by constraint name.
   *
   * @return array<string, array>
   *   The options, keyed by constraint name.
   */
  private function constraintOptions(array $constraints): array {
    return array_map(
      static fn ($options) => is_array($options) ? $options : [],
      $constraints,
    );
  }

}
