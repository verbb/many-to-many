<?php

use craft\elements\Entry;
use craft\helpers\Gql as GqlHelper;
use Tests\Support\Fixtures;
use verbb\manytomany\fields\ManyToManyField;

/**
 * Runs the callback with temporary settings on the `products` Many to Many field, then restores them.
 */
function mtmWithProductsSettings(array $settings, callable $callback): void
{
    $fields = Craft::$app->getFields();
    $field = $fields->getFieldByHandle('products');
    $original = [];

    foreach (array_keys($settings) as $name) {
        $original[$name] = $name === 'selectionCondition' ? $field->getSelectionCondition()?->getConfig() : $field->$name;
    }

    Craft::configure($field, $settings);
    expect($fields->saveField($field))->toBeTrue();
    mtmRefreshLayouts();

    try {
        $callback();
    } finally {
        $field = $fields->getFieldByHandle('products');
        Craft::configure($field, $original);
        $fields->saveField($field);
        mtmRefreshLayouts();
    }
}

it('ignores submissions to a read-only field and renders it without controls', function() {
    mtmWithProductsSettings(['readOnly' => true], function() {
        $useCase = mtmUseCase();
        $existing = mtmProduct([], ['useCases' => [$useCase->id]]);
        $other = mtmProduct();

        expect(mtmSubmit(mtmFresh($useCase), 'products', [$other->id]))->toBeTrue()
            ->and(mtmForwardIds($existing, 'useCases'))->toBe([$useCase->id])
            ->and(mtmForwardIds($other, 'useCases'))->toBe([])
            ->and(mtmRenderedIds(mtmInputHtml(mtmFresh($useCase), 'products')))->toBe([$existing->id])
            ->and(mtmInputHtml(mtmFresh($useCase), 'products'))->not->toContain('add icon dashed');
    });
});

it('requires the minimum number of relations when any are selected', function() {
    mtmWithProductsSettings(['minRelations' => 2], function() {
        $useCase = mtmUseCase();
        [$a, $b] = [mtmProduct(), mtmProduct()];

        expect(mtmSubmit($useCase, 'products', [$a->id]))->toBeFalse()
            ->and($useCase->getErrors('products'))->toBe(['Select at least 2 elements.'])
            ->and(mtmSubmit(mtmFresh($useCase), 'products', [$a->id, $b->id]))->toBeTrue()
            ->and(mtmSubmit(mtmFresh($useCase), 'products', []))->toBeTrue();
    });
});

it('rejects a minimum above the maximum', function() {
    $field = new ManyToManyField(['minRelations' => 3, 'maxRelations' => 2]);
    $field->validate(['minRelations']);

    expect($field->getErrors('minRelations'))->not->toBeEmpty();
});

it('sorts related elements for display without changing the source order', function() {
    $useCase = mtmUseCase();
    $zebra = mtmEntry('products', 'product', 'Zebra', [], ['useCases' => [$useCase->id]]);
    $apple = mtmEntry('products', 'product', 'Apple', [], ['useCases' => [$useCase->id]]);
    $mango = mtmEntry('products', 'product', 'Mango', [], ['useCases' => [$useCase->id]]);

    mtmWithProductsSettings(['sortBy' => ManyToManyField::SORT_TITLE], function() use ($useCase, $apple, $mango, $zebra) {
        $expected = [$apple->id, $mango->id, $zebra->id];
        $eager = Entry::find()->id($useCase->id)->with(['products'])->one();

        expect(mtmReverseIds($useCase, 'products'))->toBe($expected)
            ->and($eager->getFieldValue('products')->ids()->all())->toBe($expected)
            ->and(mtmRenderedIds(mtmInputHtml(mtmFresh($useCase), 'products')))->toBe($expected);
    });
});

it('rejects relating an element to itself unless allowed', function() {
    $field = new ManyToManyField(['allowSelfRelations' => false]);
    $product = mtmProduct();

    // Products relating to products through the topic pairing isn't set up, so check the rule directly.
    $selection = ['ids' => [$product->id], 'valid' => true];
    $method = new ReflectionMethod($field, '_selectionIsValid');

    expect($method->invoke($field, $product, $selection))->toBeFalse()
        ->and($product->getErrors())->not->toBeEmpty();

    $allowed = new ManyToManyField(['allowSelfRelations' => true]);
    $product->clearErrors();

    expect($method->invoke($allowed, $product, $selection))->toBeTrue();
});

it('enforces the selectable elements condition on save as well as in the selector', function() {
    $bundleType = Craft::$app->getEntries()->getEntryTypeByHandle('bundle');
    $condition = Entry::createCondition();
    $rule = new \craft\elements\conditions\entries\TypeConditionRule();
    $rule->setValues([$bundleType->uid]);
    $condition->addConditionRule($rule);

    mtmWithProductsSettings(['selectionCondition' => $condition->getConfig()], function() {
        $useCase = mtmUseCase();
        $bundle = mtmProduct([], [], 'bundle');
        $product = mtmProduct();

        expect(Fixtures::field('products')->getSelectionCondition())->not->toBeNull()
            ->and(mtmSubmit($useCase, 'products', [$product->id]))->toBeFalse()
            ->and($useCase->getErrors('products'))->toBe(['One or more selected elements are not allowed.'])
            ->and(mtmSubmit(mtmFresh($useCase), 'products', [$bundle->id]))->toBeTrue()
            ->and(mtmForwardIds($bundle, 'useCases'))->toBe([$useCase->id]);
    });
});

it('sorts an element query by the number of related elements', function() {
    $none = mtmUseCase();
    $two = mtmUseCase();
    $one = mtmUseCase();
    mtmProduct([], ['useCases' => [$two->id, $one->id]]);
    mtmProduct([], ['useCases' => [$two->id]]);

    $option = Fixtures::field('products')->getSortOption();
    expect($option['orderBy'])->toBeString();

    // Craft's element index appends the direction to the option's SQL, as this does.
    $ids = Entry::find()->id([$none->id, $two->id, $one->id])->orderBy(new \yii\db\Expression($option['orderBy'] . ' DESC'))->ids();

    expect(array_map('intval', $ids))->toBe([$two->id, $one->id, $none->id]);
});

it('counts related elements through eager loading and GraphQL', function() {
    $useCase = mtmUseCase();
    mtmProduct([], ['useCases' => [$useCase->id]]);
    mtmProduct([], ['useCases' => [$useCase->id]]);

    $eager = Entry::find()->id($useCase->id)->with([['products', ['count' => true]]])->one();
    $result = Craft::$app->getGql()->executeQuery(GqlHelper::createFullAccessSchema(), sprintf('{ entry(id: %d) { ... on useCase_Entry { _count(field: "products") } } }', $useCase->id));

    expect($eager->getEagerLoadedElementCount('products'))->toBe(2)
        ->and($result['errors'] ?? [])->toBe([])
        ->and($result['data']['entry']['_count'])->toBe(2);
});
