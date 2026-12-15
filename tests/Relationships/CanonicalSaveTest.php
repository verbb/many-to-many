<?php

use Tests\Support\Fixtures;

it('adds the target to each selected source element', function() {
    $productA = mtmProduct();
    $productB = mtmProduct();
    $useCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'products', [$productA->id, $productB->id]))->toBeTrue()
        ->and(mtmForwardIds($productA, 'useCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($productB, 'useCases'))->toBe([$useCase->id])
        ->and(mtmReverseIds($useCase, 'products'))->toEqualCanonicalizing([$productA->id, $productB->id]);
});

it('removes the target from source elements that are deselected', function() {
    $productA = mtmProduct();
    $productB = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$productA->id, $productB->id]);

    $useCase = mtmFresh($useCase);
    expect(mtmSubmit($useCase, 'products', [$productB->id]))->toBeTrue()
        ->and(mtmForwardIds($productA, 'useCases'))->toBe([])
        ->and(mtmForwardIds($productB, 'useCases'))->toBe([$useCase->id]);
});

it('clears every relation when the selection is emptied', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$product->id]);

    expect(mtmSubmit(mtmFresh($useCase), 'products', []))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('saves only the source elements whose relations changed', function() {
    $kept = mtmProduct();
    $removed = mtmProduct();
    $added = mtmProduct();
    $untouched = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$kept->id, $removed->id]);

    $useCase = mtmFresh($useCase);
    $saved = mtmCaptureSaves(fn() => mtmSubmit($useCase, 'products', [$kept->id, $added->id]));

    expect($saved)->toContain($useCase->id, $removed->id, $added->id)
        ->and($saved)->not->toContain($kept->id)
        ->and($saved)->not->toContain($untouched->id);
});

it('keeps the existing relations and their order on the source field', function() {
    $disabledUseCase = mtmUseCase(['enabled' => false]);
    $firstUseCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$firstUseCase->id, $disabledUseCase->id]]);
    $newUseCase = mtmUseCase();

    expect(mtmSubmit($newUseCase, 'products', [$product->id]))->toBeTrue()
        // Current behaviour appends the new target. Phase 2 respects the source field's default placement.
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$firstUseCase->id, $disabledUseCase->id, $newUseCase->id]);
});

it('reflects relations made from the source side', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$useCase->id]]);

    expect(mtmReverseIds($useCase, 'products'))->toBe([$product->id]);
});

it('only returns live source elements on the front end value', function() {
    $useCase = mtmUseCase();
    $live = mtmProduct([], ['useCases' => [$useCase->id]]);
    mtmProduct(['enabled' => false], ['useCases' => [$useCase->id]]);
    mtmProduct(['postDate' => new DateTime('+1 week')], ['useCases' => [$useCase->id]]);

    expect(mtmReverseIds($useCase, 'products'))->toBe([$live->id]);
});

it('rejects a selection above the maximum relations', function() {
    $useCase = mtmUseCase();
    $productA = mtmProduct();
    $productB = mtmProduct();

    expect(mtmSubmit($useCase, 'productsLimited', [$productA->id, $productB->id]))->toBeFalse()
        ->and($useCase->getErrors('productsLimited'))->not->toBeEmpty()
        ->and(mtmForwardIds($productA, 'useCases'))->toBe([])
        ->and(mtmForwardIds($productB, 'useCases'))->toBe([]);
});

it('accepts a selection at the maximum relations', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct();

    expect(mtmSubmit($useCase, 'productsLimited', [$product->id]))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});

it('rejects source entries of a type that is not allowed', function() {
    $useCase = mtmUseCase();
    $bundle = mtmProduct([], [], 'bundle');

    expect(mtmSubmit($useCase, 'productsTyped', [$bundle->id]))->toBeFalse()
        ->and($useCase->getErrors('productsTyped'))->not->toBeEmpty()
        ->and(mtmForwardIds($bundle, 'useCases'))->toBe([]);
});

it('rejects source entries whose layout lacks the associated field', function() {
    $useCase = mtmUseCase();
    $accessory = mtmProduct([], [], 'accessory');

    expect(mtmSubmit($useCase, 'products', [$accessory->id]))->toBeFalse()
        ->and($useCase->getErrors('products'))->not->toBeEmpty();
});

it('rejects IDs that are not in the linked section', function() {
    $useCase = mtmUseCase();
    $otherUseCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'products', [$otherUseCase->id]))->toBeFalse()
        ->and($useCase->getErrors('products'))->not->toBeEmpty()
        ->and(mtmReverseIds($useCase, 'products'))->toBe([]);
});

it('rejects malformed submitted IDs', function() {
    $useCase = mtmUseCase();
    $useCase->setFieldValueFromRequest('products', ['add' => ['not-an-id']]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeFalse()
        ->and($useCase->getErrors('products'))->not->toBeEmpty();
});

it('keeps the submitted selection after another validation error', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct();
    $useCase->title = '';
    $useCase->setScenario(\craft\base\Element::SCENARIO_LIVE);
    $useCase->setFieldValueFromRequest('products', ['add' => [(string)$product->id]]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeFalse()
        ->and(array_map(fn($element) => $element->id, $useCase->getFieldValue('products')))->toBe([$product->id])
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('relates the canonical target on the secondary site', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $secondaryUseCase = mtmFresh($useCase, Fixtures::secondarySite()->id);

    expect(mtmSubmit($secondaryUseCase, 'products', [$product->id]))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id])
        ->and(mtmReverseIds($useCase, 'products'))->toBe([$product->id]);
});
