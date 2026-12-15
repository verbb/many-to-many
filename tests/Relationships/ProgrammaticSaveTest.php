<?php

use craft\elements\Entry;
use Tests\Support\Fixtures;
use verbb\manytomany\ManyToMany;

it('writes element IDs set in code on a canonical target', function() {
    $kept = mtmProduct();
    $removed = mtmProduct();
    $added = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$kept->id, $removed->id]);

    $useCase = mtmFresh($useCase);
    $useCase->setFieldValue('products', [$kept->id, $added->id]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeTrue()
        ->and(mtmForwardIds($kept, 'useCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($removed, 'useCases'))->toBe([])
        ->and(mtmForwardIds($added, 'useCases'))->toBe([$useCase->id]);
});

it('accepts elements as well as IDs set in code', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $useCase->setFieldValue('products', [mtmFresh($product)]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});

it('returns the value set in code until the element is saved', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $useCase->setFieldValue('products', [$product->id]);

    expect(array_map(fn($element) => $element->id, $useCase->getFieldValue('products')))->toBe([$product->id]);
});

it('writes a value set in code on a new element', function() {
    $product = mtmProduct();
    $useCase = new Entry([
        'sectionId' => Craft::$app->getEntries()->getSectionByHandle('useCases')->id,
        'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('useCase')->id,
        'title' => 'New programmatic use case',
    ]);
    $useCase->setFieldValue('products', [$product->id]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});

it('writes a value posted for a new element', function() {
    $product = mtmProduct();
    $useCase = new Entry([
        'sectionId' => Craft::$app->getEntries()->getSectionByHandle('useCases')->id,
        'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('useCase')->id,
        'title' => 'New posted use case',
    ]);

    expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});

it('trusts console code without a signed-in user', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    mtmActAs(null);
    $useCase->setFieldValue('products', [$product->id]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});

it('checks the signed-in user’s permissions for values set in code', function() {
    $hidden = mtmProduct();
    mtmActAs(Fixtures::editor());
    $useCase = mtmUseCase();
    $useCase->setFieldValue('products', [$hidden->id]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeFalse()
        ->and($useCase->getErrors('products'))->not->toBeEmpty()
        ->and(mtmForwardIds($hidden, 'useCases'))->toBe([]);
});

it('validates values set in code like posted ones', function() {
    $useCase = mtmUseCase();
    $useCase->setFieldValue('productsLimited', [mtmProduct()->id, mtmProduct()->id]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeFalse()
        ->and($useCase->getErrors('productsLimited'))->not->toBeEmpty();

    $useCase = mtmFresh($useCase);
    $useCase->setFieldValue('products', [mtmUseCase()->id]);

    expect(Craft::$app->getElements()->saveElement($useCase))->toBeFalse()
        ->and($useCase->getErrors('products'))->not->toBeEmpty();
});

it('does not restore relations removed from the source side when the target is saved again', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct();
    mtmSubmit($useCase, 'products', [$product->id]);

    // The target's stored content still lists the product after the source side removes it.
    $product = mtmFresh($product);
    $product->setFieldValue('useCases', []);
    mtmSave($product);

    $useCase = mtmFresh($useCase);
    $useCase->title .= ' edited';
    mtmSave($useCase);
    Craft::$app->getElements()->resaveElements(Entry::find()->id($useCase->id), true, true, true);

    expect(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('does not copy reverse relations when a target is duplicated', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$product->id]);

    $duplicate = Craft::$app->getElements()->duplicateElement(mtmFresh($useCase));

    expect(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id])
        ->and($duplicate->id)->not->toBe($useCase->id);
});

it('sets related elements directly through the relations service', function() {
    $kept = mtmProduct();
    $added = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$kept->id]);
    $relations = ManyToMany::$plugin->getRelations();

    expect($relations->setRelatedElements(mtmFresh($useCase), 'products', [$kept->id, $added->id]))->toBeTrue()
        ->and(mtmForwardIds($kept, 'useCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($added, 'useCases'))->toBe([$useCase->id]);

    $target = mtmFresh($useCase);
    expect($relations->setRelatedElements($target, 'products', ['nope']))->toBeFalse()
        ->and($target->getErrors('products'))->not->toBeEmpty()
        ->and($relations->setRelatedElements($target, 'notAField', [$kept->id]))->toBeFalse();
});

it('does not restore stale stored IDs when a cloned target is saved', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct();
    mtmSubmit($useCase, 'products', [$product->id]);
    $product = mtmFresh($product);
    $product->setFieldValue('useCases', []);
    mtmSave($product);

    // Clones report every field as dirty, and this one still carries the IDs stored before the removal.
    $clone = clone mtmFresh($useCase);
    mtmSave($clone);

    expect(mtmForwardIds($product, 'useCases'))->toBe([]);
});
