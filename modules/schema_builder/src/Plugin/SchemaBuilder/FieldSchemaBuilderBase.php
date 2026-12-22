<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;

/**
 * Base class for a plugin that changes a field.
 */
abstract class FieldSchemaBuilderBase extends PluginBase implements FieldSchemaBuilderInterface, ContainerFactoryPluginInterface {}
