# Custom Relation Sources

A relation source tells Many to Many how to work with one element type. It says which groups of elements an editor can link to, how to find related elements, how to eager-load them and how to expose them to GraphQL. Many to Many includes sources for entries, categories, users and assets, plus Commerce products and Verbb Events events when those plugins are installed. Write a custom relation source when a plugin's own element type owns relation fields that should be editable from the other side.

The example on this page adds support for Craft tags, which Many to Many doesn't include on its own. A tag group becomes the linked source, so a Many to Many field on use case entries could list and edit the tags whose Entries field relates to each use case.

## Create the Relation Source Class

Extend `verbb\manytomany\base\RelationSource`. It handles finding elements, inverse lookups, eager loading and `:empty:` conditions, using the methods you implement to narrow each query to the chosen source.

```php
<?php
namespace modules\sitemodule\sources;

use Craft;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Tag;
use craft\elements\db\ElementQueryInterface;
use craft\gql\arguments\elements\Tag as TagArguments;
use craft\gql\interfaces\elements\Tag as TagInterface;
use craft\gql\resolvers\elements\Tag as TagResolver;
use craft\helpers\Gql;
use verbb\manytomany\base\RelationSource;

class TagSource extends RelationSource
{
    public function elementType(): string
    {
        return Tag::class;
    }

    public function label(): string
    {
        return Craft::t('app', 'Tags');
    }

    public function sourceType(): string
    {
        return 'tagGroup';
    }

    public function sourceLabel(): string
    {
        return 'Linked Tag Group';
    }

    public function sourceInstructions(): string
    {
        return 'Choose the tag group containing the tags that own the associated field.';
    }

    public function sourceOptions(): array
    {
        $options = [];

        foreach (Craft::$app->getTags()->getAllTagGroups() as $group) {
            $options[$group->uid] = $group->name;
        }

        return $options;
    }

    public function sourceExists(string $sourceValue): bool
    {
        return Craft::$app->getTags()->getTagGroupByUid($sourceValue) !== null;
    }

    public function defaultSelectionLabel(): string
    {
        return 'Add a tag';
    }

    public function selectorSources(string $sourceValue): array
    {
        return ["taggroup:$sourceValue"];
    }

    public function getEagerLoadingGqlConditions(string $sourceValue): ?array
    {
        if (!in_array($sourceValue, Gql::extractAllowedEntitiesFromSchema()['taggroups'] ?? [], true)) {
            return null;
        }

        return ['groupId' => [$this->_groupId($sourceValue)]];
    }

    public function gqlInterface(): string
    {
        return TagInterface::class;
    }

    public function gqlArguments(): string
    {
        return TagArguments::class;
    }

    public function gqlResolver(): string
    {
        return TagResolver::class;
    }

    public function applySource(ElementQueryInterface $query, string $sourceValue): void
    {
        $query->groupId($this->_groupId($sourceValue));
    }

    protected function _sourceCriteria(string $sourceValue): array
    {
        return ['groupId' => $this->_groupId($sourceValue)];
    }

    protected function _applyExistsSource(Query $query, string $sourceValue, string $namespace): void
    {
        $query
            ->innerJoin(["tags_$namespace" => Table::TAGS], "[[tags_$namespace.id]] = [[elements_$namespace.id]]")
            ->andWhere(["tags_$namespace.groupId" => $this->_groupId($sourceValue)]);
    }

    private function _groupId(string $sourceValue): int
    {
        return Craft::$app->getTags()->getTagGroupByUid($sourceValue)?->id ?? 0;
    }
}
```

## Register the Relation Source

Many to Many finds relation sources through the `registerRelationSourceTypes` event. Register your class from your module or plugin’s `init()` method.

```php
use craft\events\RegisterComponentTypesEvent;
use modules\sitemodule\sources\TagSource;
use verbb\manytomany\services\RelationSources;
use yii\base\Event;

Event::on(RelationSources::class, RelationSources::EVENT_REGISTER_RELATION_SOURCE_TYPES, function(RegisterComponentTypesEvent $event) {
    $event->types[] = TagSource::class;
});
```

Each element type can only have one relation source, so registering a second source for an element type that already has one throws an error. Once it's registered, the element type appears in the **Linked Element Type** setting of every Many to Many field.

## Methods

::: reference
### `elementType()`

Returns the element class this source handles, such as `craft\elements\Tag`.

**Returns:** `string`
:::

::: reference
### `label()`

Returns the name shown in the **Linked Element Type** setting.

**Returns:** `string`
:::

::: reference
### `sourceType()`

Returns a short identifier for the kind of source, such as `tagGroup`. It's saved with the field's settings, so keep it the same once fields use it.

**Returns:** `string`
:::

::: reference
### `sourceLabel()`

Returns the label for the setting where the source is chosen, such as **Linked Tag Group**.

**Returns:** `string`
:::

::: reference
### `sourceInstructions()`

Returns the instructions shown under that setting.

**Returns:** `string`
:::

::: reference
### `sourceOptions()`

Returns the sources an editor can choose from, as an array of names indexed by UID.

**Returns:** `array`
:::

::: reference
### `sourceExists()`

Returns whether a saved source UID still exists, so fields pointing at a deleted source can be flagged as misconfigured.

**Arguments:** `string $sourceValue`

**Returns:** `bool`
:::

::: reference
### `defaultSelectionLabel()`

Returns the text on the field's add button when the field has no **Selection Label**.

**Returns:** `string`
:::

::: reference
### `selectorSources()`

Returns the element index source keys the element selector shows for a source, such as `taggroup:{uid}`.

**Arguments:** `string $sourceValue`

**Returns:** `array|string`
:::

::: reference
### `selectorCriteria()`

Returns extra element query criteria for the element selector. The base class returns none.

**Arguments:** `string $sourceValue`

**Returns:** `array`
:::

::: reference
### `getEagerLoadingGqlConditions()`

Returns the criteria GraphQL eager loading should use, or `null` when the current schema can't access the source.

**Arguments:** `string $sourceValue`

**Returns:** `array|null`
:::

::: reference
### `gqlInterface()`

Returns the GraphQL interface class for the element type.

**Returns:** `string`
:::

::: reference
### `gqlArguments()`

Returns the GraphQL arguments class for the element type, which sets the arguments the field accepts.

**Returns:** `string`
:::

::: reference
### `gqlResolver()`

Returns the GraphQL resolver class used when the field is queried with arguments.

**Returns:** `string`
:::

::: reference
### `applySource()`

Narrows an element query to the elements in a source.

**Arguments:** `ElementQueryInterface $query`, `string $sourceValue`

**Returns:** `void`
:::

::: reference
### `_sourceCriteria()`

Returns the same restriction as `applySource()`, as an array of element query criteria for eager loading.

**Arguments:** `string $sourceValue`

**Returns:** `array`
:::

::: reference
### `_applyExistsSource()`

Adds the source restriction to the subquery behind `:empty:` and `:notempty:`. The subquery's elements table is aliased as `elements_{namespace}`, so join your element's table to that alias with the same namespace.

**Arguments:** `Query $query`, `string $sourceValue`, `string $namespace`

**Returns:** `void`
:::
