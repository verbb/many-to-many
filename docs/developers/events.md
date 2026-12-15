# Events

Many to Many provides events for extending its functionality. Modules and plugins can register event listeners, typically in their `init()` methods, to change Many to Many’s behaviour.

## Relationship Events

### The `beforeSaveRelationship` Event

The event that is triggered after a change to a Many to Many field has been validated, and before any related element is saved.

The event's `element` is the element the Many to Many field belongs to, `field` is the Many to Many field, and `addedElements` and `removedElements` hold the related elements gaining or losing their relationship. Set `isValid` to `false` to reject the change. The element being edited then fails to save, and none of the related elements change. Add an error to the element so the editor knows why, otherwise they see a general error on the field.

```php
use verbb\manytomany\events\RelationshipEvent;
use verbb\manytomany\services\Relations;
use yii\base\Event;

Event::on(Relations::class, Relations::EVENT_BEFORE_SAVE_RELATIONSHIP, function(RelationshipEvent $event) {
    // Stop more than 10 recipes being added to an ingredient in one save.
    if (count($event->addedElements) > 10) {
        $event->isValid = false;
        $event->element->addError($event->field->handle, 'Add up to 10 recipes at a time.');
    }
});
```

### The `afterSaveRelationship` Event

The event that is triggered after every related element affected by a Many to Many change has been saved.

The event has the same `element`, `field`, `addedElements` and `removedElements` properties as `beforeSaveRelationship`. The change has already been saved, so setting `isValid` has no effect.

```php
use Craft;
use verbb\manytomany\events\RelationshipEvent;
use verbb\manytomany\services\Relations;
use yii\base\Event;

Event::on(Relations::class, Relations::EVENT_AFTER_SAVE_RELATIONSHIP, function(RelationshipEvent $event) {
    foreach ($event->addedElements as $recipe) {
        Craft::info("Recipe {$recipe->id} now uses ingredient {$event->element->id}.", __METHOD__);
    }
});
```

## Relation Source Events

### The `registerRelationSourceTypes` Event

The event that is triggered when Many to Many collects the element types a Many to Many field can link to.

Add your relation source class to the event's `types` to support another element type. [Custom Relation Sources](custom-relation-sources.md) explains how to write one.

```php
use craft\events\RegisterComponentTypesEvent;
use verbb\manytomany\services\RelationSources;
use yii\base\Event;

Event::on(RelationSources::class, RelationSources::EVENT_REGISTER_RELATION_SOURCE_TYPES, function(RegisterComponentTypesEvent $event) {
    $event->types[] = TagSource::class;
});
```
