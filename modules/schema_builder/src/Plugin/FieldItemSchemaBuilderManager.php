<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderInterface;

/**
 * Finds the plugins that change a field item.
 *
 * @extends \Drupal\schema_builder\Plugin\SchemaBuilderManagerBase<\Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderInterface>
 */
final class FieldItemSchemaBuilderManager extends SchemaBuilderManagerBase {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache, ModuleHandlerInterface $module_handler) {
    parent::__construct(
      'Plugin/SchemaBuilder/Item',
      $namespaces,
      $module_handler,
      FieldItemSchemaBuilderInterface::class,
      FieldItemSchemaBuilder::class,
    );
    $this->alterInfo('schema_builder_item_info');
    $this->setCacheBackend($cache, 'schema_builder_item_plugins');
  }

}
