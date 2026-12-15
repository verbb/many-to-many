<?php

use craft\fields\BaseRelationField;
use Tests\Support\Fixtures;
use verbb\manytomany\ManyToMany;
use verbb\manytomany\events\RelationshipEvent;
use verbb\manytomany\services\Relations;
use yii\base\Event;

/**
 * Runs the callback with temporary settings on the `useCases` source field, then restores them.
 */
function mtmWithSourceFieldSettings(array $settings, callable $callback): void
{
    $fields = Craft::$app->getFields();
    $field = $fields->getFieldByHandle('useCases');
    $original = array_intersect_key($field->getSettings(), $settings);
    Craft::configure($field, $settings);
    $fields->saveField($field);
    mtmRefreshLayouts();

    try {
        $callback();
    } finally {
        $field = $fields->getFieldByHandle('useCases');
        Craft::configure($field, $original);
        $fields->saveField($field);
        mtmRefreshLayouts();
    }
}


it('adds the target at the beginning when the source field places new relations there', function() {
    mtmWithSourceFieldSettings(['defaultPlacement' => BaseRelationField::DEFAULT_PLACEMENT_BEGINNING], function() {
        $existing = mtmUseCase();
        $product = mtmProduct([], ['useCases' => [$existing->id]]);
        $useCase = mtmUseCase();

        expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeTrue()
            ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id, $existing->id]);
    });
});

it('rejects a source element that already has the source field’s maximum relations', function() {
    mtmWithSourceFieldSettings(['maxRelations' => 1], function() {
        $existing = mtmUseCase();
        $full = mtmProduct([], ['useCases' => [$existing->id]]);
        $useCase = mtmUseCase();

        expect(mtmSubmit($useCase, 'products', [$full->id]))->toBeFalse()
            ->and($useCase->getErrors('products'))->toBe(['One or more selected elements already have the maximum number of relations.'])
            ->and(mtmForwardIds($full, 'useCases'))->toBe([$existing->id]);
    });
});

it('fires events before and after a relationship change', function() {
    $added = mtmProduct();
    $removed = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$removed->id]);
    $fired = [];

    $before = function(RelationshipEvent $event) use (&$fired) {
        $fired['before'] = [array_map(fn($e) => $e->id, $event->addedElements), array_map(fn($e) => $e->id, $event->removedElements), $event->field->handle];
    };
    $after = function(RelationshipEvent $event) use (&$fired) {
        $fired['after'] = [array_map(fn($e) => $e->id, $event->addedElements), array_map(fn($e) => $e->id, $event->removedElements), $event->element->id];
    };
    Event::on(Relations::class, Relations::EVENT_BEFORE_SAVE_RELATIONSHIP, $before);
    Event::on(Relations::class, Relations::EVENT_AFTER_SAVE_RELATIONSHIP, $after);

    try {
        mtmSubmit(mtmFresh($useCase), 'products', [$added->id]);
    } finally {
        Event::off(Relations::class, Relations::EVENT_BEFORE_SAVE_RELATIONSHIP, $before);
        Event::off(Relations::class, Relations::EVENT_AFTER_SAVE_RELATIONSHIP, $after);
    }

    expect($fired['before'])->toBe([[$added->id], [$removed->id], 'products'])
        ->and($fired['after'])->toBe([[$added->id], [$removed->id], $useCase->id]);
});

it('lets an event handler reject a relationship change', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $veto = function(RelationshipEvent $event) {
        $event->isValid = false;
        $event->element->addError($event->field->handle, 'Not today.');
    };
    Event::on(Relations::class, Relations::EVENT_BEFORE_SAVE_RELATIONSHIP, $veto);

    try {
        $saved = mtmSubmit($useCase, 'products', [$product->id]);
    } finally {
        Event::off(Relations::class, Relations::EVENT_BEFORE_SAVE_RELATIONSHIP, $veto);
    }

    expect($saved)->toBeFalse()
        ->and($useCase->getErrors('products'))->toBe(['Not today.'])
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('rolls back the target save when a source element fails to save', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $originalTitle = $useCase->title;
    $fail = function(\craft\events\ModelEvent $event) use ($product) {
        if ($event->sender->id === $product->id) {
            $event->isValid = false;
        }
    };
    Event::on(\craft\elements\Entry::class, \craft\elements\Entry::EVENT_BEFORE_SAVE, $fail);

    $useCase = mtmFresh($useCase);
    $useCase->title = 'Changed title';
    $error = null;

    try {
        $saved = mtmSubmit($useCase, 'products', [$product->id]);
    } catch (Throwable $e) {
        $saved = false;
        $error = $e;
    } finally {
        Event::off(\craft\elements\Entry::class, \craft\elements\Entry::EVENT_BEFORE_SAVE, $fail);
    }

    // Craft's save action catches this exception and redisplays its element, so it must be the target.
    expect($saved)->toBeFalse()
        ->and($error)->toBeInstanceOf(\craft\errors\InvalidElementException::class)
        ->and($error->element)->toBe($useCase)
        ->and($useCase->getErrors('products')[0] ?? '')->toContain($product->title)
        ->and(mtmFresh($useCase)->title)->toBe($originalTitle)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('registers the built-in relation sources and rejects duplicates', function() {
    $sources = ManyToMany::$plugin->getRelationSources();

    expect(array_keys($sources->getAllSources()))->toBe([
        \craft\elements\Entry::class,
        \craft\elements\Category::class,
        \craft\elements\User::class,
        \craft\elements\Asset::class,
        // Registered because the test app has Commerce and Events enabled.
        \craft\commerce\elements\Product::class,
        \verbb\events\elements\Event::class,
        // Registered through the event in Pest.php.
        \craft\elements\Tag::class,
    ]);

    $duplicate = function(\craft\events\RegisterComponentTypesEvent $event) {
        $event->types[] = \verbb\manytomany\sources\EntrySource::class;
    };
    Event::on(\verbb\manytomany\services\RelationSources::class, \verbb\manytomany\services\RelationSources::EVENT_REGISTER_RELATION_SOURCE_TYPES, $duplicate);

    try {
        expect(fn() => (new \verbb\manytomany\services\RelationSources())->getAllSources())->toThrow(\yii\base\InvalidConfigException::class);
    } finally {
        Event::off(\verbb\manytomany\services\RelationSources::class, \verbb\manytomany\services\RelationSources::EVENT_REGISTER_RELATION_SOURCE_TYPES, $duplicate);
    }
});

it('keeps the deprecated class names and service getter working', function() {
    expect(ManyToMany::$plugin->getService())->toBe(ManyToMany::$plugin->getRelations())
        ->and(ManyToMany::$plugin->get('service'))->toBe(ManyToMany::$plugin->getRelations())
        ->and(ManyToMany::$plugin->getRelations())->toBeInstanceOf(\verbb\manytomany\services\Service::class)
        ->and(\verbb\manytomany\sources\RelationSources::get(\craft\elements\Entry::class))->toBeInstanceOf(\verbb\manytomany\sources\RelationSourceInterface::class)
        ->and(\verbb\manytomany\sources\RelationSources::get(\craft\elements\Entry::class))->toBeInstanceOf(\verbb\manytomany\sources\AbstractRelationSource::class)
        ->and(Fixtures::field('products')->getSourceAdapter())->toBeInstanceOf(\verbb\manytomany\base\RelationSourceInterface::class);
});
