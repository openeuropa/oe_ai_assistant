<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderInterface;

/**
 * Finds the plugins that change a field.
 *
 * @extends \Drupal\schema_builder\Plugin\SchemaBuilderManagerBase<\Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderInterface>
 */
final class FieldSchemaBuilderManager extends SchemaBuilderManagerBase {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache, ModuleHandlerInterface $module_handler) {
    parent::__construct(
      'Plugin/SchemaBuilder/Field',
      $namespaces,
      $module_handler,
      FieldSchemaBuilderInterface::class,
      FieldSchemaBuilder::class,
    );
    $this->alterInfo('schema_builder_field_info');
    $this->setCacheBackend($cache, 'schema_builder_field_plugins');
  }

}
