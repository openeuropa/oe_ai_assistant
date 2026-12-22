# Schema Builder

This module describes a content entity bundle as a JSON Schema. It walks the fields of the bundle and runs plugins,
called builders, at each level. The builders change read-only nodes. At the end, a writer turns the nodes into the JSON
Schema. The content of a schema depends on which builders are installed.

The schema describes **denormalization input**. It states what a payload must look like for
`$serializer->deserialize()` to turn it back into an entity. It does not describe what the entity serializes to, and
the two shapes differ.

## Calling it

The service builds the schema of one bundle.

```php
$schema = $this->schemaBuilder->get('node', 'oe_news');
```

The service is `Drupal\schema_builder\SchemaBuilderInterface`. The third argument is a list of option objects. See
[Options](#options).

```php
$schema = $this->schemaBuilder->get('node', 'oe_news', [new Import(), $mode]);
```

The same schema can be printed from the command line:

```bash
drush schema-builder:dump oe_news
drush schema-builder:dump hero --entity-type=paragraph
drush schema-builder:dump oe_news --out=/tmp/oe_news.json
```

To see which builder set each keyword, add `--trace`. The command then prints the changes instead of the schema:

```
drush schema-builder:dump oe_news --trace

node:oe_news title
  items.properties.value.type = "string" [data_type, weight -10]
  items.properties.value.maxLength = 255 [length, weight 0]
```

In code, pass a `Drupal\schema_builder\Trace\SchemaTrace` as an option and read its entries afterwards:

```php
$trace = new SchemaTrace();
$schema = $this->schemaBuilder->get('node', 'oe_news', [$trace]);
$entries = $trace->getEntries();
```

## The result

A required, single-valued string field with a maximum length looks like this in the schema:

```json
"title": {
  "type": "array",
  "items": {
    "type": "object",
    "properties": {"value": {"type": "string", "maxLength": 255}},
    "additionalProperties": false,
    "required": ["value"]
  },
  "maxItems": 1,
  "minItems": 1,
  "description": "Title"
}
```

Every field is an array, whatever its cardinality, because that is the structure the denormalizer expects. A field
contains items, and an item contains the columns of the field type.

An `entity_reference_revisions` field describes whole entities instead of a reference to one. Each variant contains the
name of its bundle, which shows the bundle a payload is for:

```json
"field_content_paragraphs": {
  "type": "array",
  "items": {
    "type": "object",
    "oneOf": [
      {"type": "object", "properties": {"type": {"...": "const text_block"}, "field_text_body": {"...": "..."}}},
      {"type": "object", "properties": {"type": {"...": "const quote_block"}, "field_quote_text": {"...": "..."}}}
    ]
  }
}
```

## The three levels

`SchemaBuilder` builds the nested structure and runs the builders of each level. Each level has its own plugin type.

| Level | Attribute | Runs | Node | Context |
|----------|--------------------------|-----------------|--------------|------------------------------------------|
| Field | `FieldSchemaBuilder` | once per field | `FieldNode` | the field definition |
| Item | `FieldItemSchemaBuilder` | once per field | `ItemNode` | the field definition |
| Property | `PropertySchemaBuilder` | once per column | `PropertyNode` | the property definition, its constraints |

The property level starts from an empty `PropertyNode`, so even the type comes from a builder.

The field and item levels both describe one field. A field builder changes the list of items, so it can set the minimum
and maximum number of items or remove the field. An item builder receives all the columns of the field, so it can change
one column among the others or remove it.

### The nodes

A node is read-only. Each `with...()` method returns a new node and leaves the original node unchanged. The classes
are in `Drupal\schema_builder\Schema`.

- `PropertyNode` is one column. Its methods are `withType()`, `withConst()`, `withEnum()`, `withMinLength()`,
  `withMaxLength()`, `withMinimum()`, `withMaximum()`, `withPattern()`, `withNotPattern()`, `withFormat()`,
  `withMinItems()` and `withMaxItems()`.
- `ItemNode` is one field item. Its methods are `withProperty()`, `withMainProperty()`, `hasProperty()`,
  `withoutProperty()`, `withRequired()`, `withChoices()` and `isChoice()`.
- `FieldNode` is one field. Its methods are `withItem()`, `withMinItems()`, `withMaxItems()` and `withDescription()`.

A node merges two changes to the same keyword:

- `withMinLength()`, `withMinimum()` and `withMinItems()` keep the larger value.
- `withMaxLength()`, `withMaximum()` and `withMaxItems()` keep the smaller value.
- `withEnum()` keeps the values that are in both lists.
- `withType()`, `withConst()`, `withPattern()`, `withNotPattern()` and `withFormat()` throw a `\LogicException` when
  the keyword has a different value.

A node also throws a `\LogicException` when a method names a column that does not exist. `SchemaBuilder` catches the
exception. It throws a new one that names the builder, the entity type, the bundle, the field and the column, and keeps
the first exception as the previous one.

## Writing a builder

A builder is a plugin with an attribute that selects the fields it runs on, and one method.

```php
namespace Drupal\my_module\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\Format;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Describes the uri of a link field as a URI.
 */
#[PropertySchemaBuilder(
  id: 'my_module_link_uri',
  field_type: 'link',
  property_name: 'uri',
  weight: 10,
)]
final class LinkUriBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    return $property->withFormat(Format::Uri);
  }

}
```

Use the base class, the attribute and the folder of the level you want. Each `build()` receives the context and the node
of its level, and returns the changed node.

| Base class | Folder | `build()` |
|------------------------------|-------------------------------------|------------------------------------------------------|
| `FieldSchemaBuilderBase` | `src/Plugin/SchemaBuilder/Field` | `build(FieldContext, FieldNode): ?FieldNode` |
| `FieldItemSchemaBuilderBase` | `src/Plugin/SchemaBuilder/Item` | `build(ItemContext, ItemNode): ItemNode` |
| `PropertySchemaBuilderBase` | `src/Plugin/SchemaBuilder/Property` | `build(PropertyContext, PropertyNode): PropertyNode` |

Start the ID with the name of your module. Clear the cache after you add a builder.

### Dependencies

Add the services to the constructor, after the three plugin arguments. Drupal autowires them.

```php
public function __construct(
  array $configuration,
  string $plugin_id,
  array $plugin_definition,
  private readonly LanguageManagerInterface $languageManager,
) {
  parent::__construct($configuration, $plugin_id, $plugin_definition);
}
```

### Matching

A builder runs when every property its attribute declares matches, and a property left out matches anything. A
builder declaring only a field type therefore runs on that field type wherever it appears.

| Property | Matches |
|-----------------|-----------------------------------------------------------------|
| `entity_type` | the entity type being described |
| `bundle` | the bundle being described |
| `field_name` | the machine name of the field |
| `field_type` | the field type, one or a list |
| `constraint` | the level has one of these validation constraints |
| `property_name` | the column name, property level only |
| `data_type` | the typed-data type of the column, property level only |

`data_type` matches more than `field_type`. For example, `filter_format` matches every field type that stores formatted
text, contrib ones included. A list of field types would not include all of them.

A builder declaring a `constraint` only runs when the level has it, so it does not need to check for it:

```php
#[PropertySchemaBuilder(
  id: 'my_module_length',
  constraint: 'Length',
)]
```

### Weight

Builders run from the lightest to the heaviest, so the heaviest changes the node last. Give a builder matching one
bundle a heavier weight than one matching every field.

Weight is a float. Builders with the same weight run in the order of their IDs.

The builders in this module have weights between -100 and 50. A module describing its own content type needs a weight
above that.

### Changing or removing a builder

Each level has an alter hook for the plugin definitions, keyed by plugin ID: `hook_schema_builder_field_info_alter()`,
`hook_schema_builder_item_info_alter()` and `hook_schema_builder_property_info_alter()`.

```php
#[Hook('schema_builder_item_info_alter')]
public function itemInfoAlter(array &$definitions): void {
  $definitions['reference']['class'] = MyReferenceBuilder::class;
}
```

### Options

An option is an object that the caller passes to `get()` in a list. The class of the object is its key, so the list can
contain only one object of each class. Every builder can use the options, including the builders of a referenced bundle.

A builder declares the option classes it needs in its attribute:

```php
#[FieldSchemaBuilder(
  id: 'my_module_import',
  requires: Import::class,
  uses: FormMode::class,
)]
```

- `requires` is one class or a list of classes. The builder runs only when the caller passes an object of every
  class.
- `uses` is one class or a list of classes. The builder reads these options when the caller passes them. It runs
  without them.

A builder reads an option from the context. The method returns NULL when the caller did not pass the option.

```php
$mode = $context->option(FormMode::class);
```

A builder that builds a referenced bundle passes the options of its context to `bundle()`. Use `with()` to replace one
option for that bundle only. The options of the context do not change.

```php
$options = $context->options->with(new FormMode('teaser'));
$choice = $this->schemaBuilder->bundle($targetType, $bundle, $options);
```

`get()` throws an `\InvalidArgumentException` in these cases:

- A value in the list is not an object.
- Two objects have the same class.
- No builder declares the class of an object in `requires` or `uses`.

`bundle()` throws it in the last case only.

### Dropping a field

A field builder may return NULL instead of a node. The bundle then does not contain the field. A module uses this to
select the fields that it asks a model about.

A heavier builder cannot restore the field. Two builders that might disagree must read the same source.

## Included builders

The module includes builders for each of the three levels.

Field level:

- `FieldStructureBuilder` sets the maximum and minimum number of items from the cardinality and from `required`.
- `FieldDescriptionBuilder` sets the description from the field description, or from the label.
- `BundleKeyBuilder` sets the bundle field to a constant with the bundle being described.

Item level:

- `InternalPropertyBuilder` removes the columns that nothing may write to: computed, internal and serialized.
- `ItemStructureBuilder` marks the required columns.
- `ReferenceBuilder` replaces the columns of an `entity_reference_revisions` item with its target bundles.

Property level:

- `DataTypeBuilder` sets the type from the typed-data type.
- `LengthBuilder`, `RangeBuilder`, `CountBuilder`, `ChoiceBuilder`, `PatternBuilder`, `StringFormatBuilder` and
  `ConstantBuilder` convert the validation constraints of core to keywords.
- `FieldSettingsBuilder` sets the allowed values and the format from the field settings.

Naming field types one by one would cover only the ones named. These builders read the constraints instead, so a field
type that declares a `Length` gets a `maxLength` with no code written for it, core or contrib alike.

## Where the constraints come from

Drupal defines the limits of a value in three places. A builder can read all three from the context.

- The field settings, such as `max_length` or `allowed_values`.
- The field item, as a `ComplexData` constraint naming one of its columns. `StringItem` and `NumericItemBase` both
  do this, and the property definitions do not contain it. `SchemaBuilder` builds an item to read it, which needs
  no entity and no stored values.
- The property definition itself, such as `Email` on the `email` data type.

## Things to know

A builder may read the account, which makes the schema differ from one editor to the next. This module does not
cache schemas, so a caller that caches a schema has to work out the cache contexts its own builders need.

`SchemaBuilderInterface::bundle()` returns the node of a bundle, or NULL when the bundle is already being walked.
`get()` returns an empty array in that case. This prevents an endless loop when a bundle refers to itself.

The schema contains only keywords of the JSON Schema specification. A provider that enforces the schema rejects a
keyword it does not know. A builder reads other facts from the field definition.
