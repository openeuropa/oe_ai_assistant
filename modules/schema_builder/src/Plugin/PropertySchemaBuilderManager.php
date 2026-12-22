<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderInterface;

/**
 * Finds the plugins that change a column.
 *
 * @extends \Drupal\schema_builder\Plugin\SchemaBuilderManagerBase<\Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderInterface>
 */
final class PropertySchemaBuilderManager extends SchemaBuilderManagerBase {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache, ModuleHandlerInterface $module_handler) {
    parent::__construct(
      'Plugin/SchemaBuilder/Property',
      $namespaces,
      $module_handler,
      PropertySchemaBuilderInterface::class,
      PropertySchemaBuilder::class,
    );
    $this->alterInfo('schema_builder_property_info');
    $this->setCacheBackend($cache, 'schema_builder_property_plugins');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function matches(array $definition, FieldContext $context): bool {
    return $context instanceof PropertyContext
      && parent::matches($definition, $context)
      && $this->accepts($definition['property_name'], $context->propertyName)
      && $this->accepts($definition['data_type'], $context->propertyDefinition->getDataType());
  }

}
