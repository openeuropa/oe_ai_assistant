<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;

/**
 * Base class for a plugin that changes a column.
 */
abstract class PropertySchemaBuilderBase extends PluginBase implements PropertySchemaBuilderInterface, ContainerFactoryPluginInterface {}
