<?php

use craft\elements\Entry;
use Tests\Support\QueryCounter;
use verbb\manytomany\ManyToMany;

/**
 * A use case related from `$count` products.
 */
function mtmPerfUseCase(int $count): Entry
{
    $useCase = mtmUseCase();

    for ($i = 0; $i < $count; $i++) {
        mtmProduct([], ['useCases' => [$useCase->id]]);
    }

    return mtmFresh($useCase);
}

it('reads related elements with a constant number of queries', function() {
    $small = mtmPerfUseCase(2);
    $large = mtmPerfUseCase(25);

    $smallCount = QueryCounter::count(fn() => mtmFresh($small)->getFieldValue('products'));
    $largeCount = QueryCounter::count(fn() => mtmFresh($large)->getFieldValue('products'));
    QueryCounter::record('lazy read', ['2 sources' => $smallCount, '25 sources' => $largeCount]);

    expect($largeCount)->toBeLessThanOrEqual($smallCount + 2);
})->group('perf');

it('eager loads related elements without a query per target', function() {
    $small = [mtmPerfUseCase(3), mtmPerfUseCase(3)];
    $large = [];

    for ($i = 0; $i < 12; $i++) {
        $large[] = mtmPerfUseCase(3);
    }

    $load = fn(array $useCases) => function() use ($useCases) {
        foreach (Entry::find()->id(array_map(fn($useCase) => $useCase->id, $useCases))->with(['products'])->all() as $useCase) {
            $useCase->getFieldValue('products')->all();
        }
    };

    $smallCount = QueryCounter::count($load($small));
    $largeCount = QueryCounter::count($load($large));
    QueryCounter::record('eager load', ['2 targets' => $smallCount, '12 targets' => $largeCount]);

    expect($largeCount)->toBeLessThanOrEqual($smallCount + 2);
})->group('perf');

it('prepares a relationship change without a query per source element', function() {
    $products = [];

    for ($i = 0; $i < 25; $i++) {
        $products[] = mtmProduct();
    }

    $field = Craft::$app->getFields()->getFieldByHandle('products');
    $relations = ManyToMany::$plugin->getRelations();
    $prepare = fn(array $ids) => function() use ($relations, $field, $ids) {
        expect($relations->prepareRelationshipChanges($field, mtmUseCase(), $ids))->toHaveCount(count($ids));
    };

    $smallCount = QueryCounter::count($prepare([$products[0]->id, $products[1]->id]));
    $largeCount = QueryCounter::count($prepare(array_map(fn($product) => $product->id, $products)));
    QueryCounter::record('prepare change', ['2 sources' => $smallCount, '25 sources' => $largeCount]);

    // Creating the use case inside each callback costs the same in both runs.
    expect($largeCount - $smallCount)->toBeLessThanOrEqual(23 * 2);
})->group('perf');

it('saves only changed sources, with a bounded cost per source', function() {
    $save = function(int $count) {
        $products = [];

        for ($i = 0; $i < $count; $i++) {
            $products[] = mtmProduct();
        }

        $useCase = mtmUseCase();
        $ids = array_map(fn($product) => $product->id, $products);

        return QueryCounter::count(fn() => mtmSubmit($useCase, 'products', $ids));
    };

    $one = $save(1);
    $ten = $save(10);
    $perSource = ($ten - $one) / 9;
    QueryCounter::record('save', ['1 source' => $one, '10 sources' => $ten, 'per extra source' => round($perSource, 1)]);

    // Each changed source is saved through Craft, which dominates the cost. Fail if that grows unexpectedly.
    expect($perSource)->toBeLessThanOrEqual(120);
})->group('perf');

it('renders the input with no more queries than Craft’s own relation field', function() {
    // Craft queries per element while rendering chips, so compare against a native Entries field of the same size.
    $useCaseIds = array_map(fn() => mtmUseCase()->id, range(1, 25));
    $product = mtmFresh(mtmProduct([], ['useCases' => $useCaseIds]));
    $target = mtmPerfUseCase(25);

    // Warm template compilation and asset bundles so only data queries are compared.
    mtmInputHtml(mtmFresh($target), 'products');
    mtmInputHtml($product, 'useCases');

    $native = QueryCounter::count(fn() => mtmInputHtml(mtmFresh($product), 'useCases'));
    $manyToMany = QueryCounter::count(fn() => mtmInputHtml(mtmFresh($target), 'products'));
    QueryCounter::record('input render (25 elements)', ['native Entries field' => $native, 'Many to Many' => $manyToMany]);

    expect($manyToMany)->toBeLessThanOrEqual($native + 5);
})->group('perf');
