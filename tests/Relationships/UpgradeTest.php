<?php

use craft\db\Query;
use craft\db\Table;
use craft\elements\Entry;
use craft\helpers\Db;
use craft\helpers\Json;
use Tests\Support\Fixtures;
use verbb\manytomany\fields\ManyToManyField;

/**
 * 4.0.7 stored no content for the field (its `dbType()` was null) and saved only `source`, `singleField` and
 * `selectionLabel` settings. These tests rebuild that state from current fixtures.
 */
function mtmRemoveStoredValue(Entry $element, string $handle): void
{
    $layoutElementUid = $element->getFieldLayout()->getFieldByHandle($handle)->layoutElement->uid;
    $row = (new Query())->select(['id', 'content'])->from(Table::ELEMENTS_SITES)->where(['elementId' => $element->id, 'siteId' => $element->siteId])->one();
    $content = Json::decodeIfJson($row['content'] ?? '') ?: [];
    unset($content[$layoutElementUid]);

    Db::update(Table::ELEMENTS_SITES, ['content' => $content ?: null], ['id' => $row['id']]);
    Craft::$app->getElements()->invalidateCachesForElement($element);
}

it('loads a field saved with 4.0.7 settings', function() {
    $legacy = new ManyToManyField([
        'name' => 'Legacy Products',
        'handle' => 'legacyProducts',
        'source' => ['type' => 'section', 'value' => Craft::$app->getEntries()->getSectionByHandle('products')->uid],
        'singleField' => Fixtures::field('useCases')->uid,
        'selectionLabel' => null,
        // 4.0.x configs could also carry this obsolete setting.
        'rawValue' => null,
    ]);

    expect($legacy->sourceElementType)->toBe(Entry::class)
        ->and($legacy->viewMode)->toBe('list')
        ->and($legacy->maxRelations)->toBeNull()
        ->and($legacy->entryTypes)->toBe([])
        ->and($legacy->validate())->toBeTrue();
});

it('reads live relations for a canonical element with no stored value', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$useCase->id]]);
    mtmRemoveStoredValue($useCase, 'products');

    expect(mtmReverseIds($useCase, 'products'))->toBe([$product->id]);
});

it('edits a canonical element with no stored value', function() {
    $useCase = mtmUseCase();
    $existing = mtmProduct([], ['useCases' => [$useCase->id]]);
    $added = mtmProduct();
    mtmRemoveStoredValue($useCase, 'products');

    expect(mtmSubmit(mtmFresh($useCase), 'products', [$existing->id, $added->id]))->toBeTrue()
        ->and(mtmForwardIds($existing, 'useCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($added, 'useCases'))->toBe([$useCase->id]);
});

it('shows the live relations on a draft saved before 4.0.8', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$useCase->id]]);
    $draft = Craft::$app->getDrafts()->createDraft(mtmFresh($useCase), Fixtures::admin()->id);
    mtmRemoveStoredValue($draft, 'products');

    $reloaded = Entry::find()->draftId($draft->draftId)->status(null)->one();

    expect(array_map(fn($element) => $element->id, $reloaded->getFieldValue('products')))->toBe([$product->id]);
});

it('keeps relations when a draft saved before 4.0.8 is resaved and applied without touching the field', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$useCase->id]]);
    $draft = Craft::$app->getDrafts()->createDraft(mtmFresh($useCase), Fixtures::admin()->id);
    mtmRemoveStoredValue($draft, 'products');

    // The control panel posts back whatever the input displayed.
    $reloaded = Entry::find()->draftId($draft->draftId)->status(null)->one();
    $displayed = array_map(fn($element) => $element->id, $reloaded->getFieldValue('products'));
    $reloaded->title .= ' edited';
    mtmSubmit($reloaded, 'products', $displayed);
    Craft::$app->getDrafts()->applyDraft(Entry::find()->draftId($draft->draftId)->status(null)->one());

    expect(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});

it('rejects applying an unsigned draft selection, and accepts it once an authorized user resaves it', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $draft = Craft::$app->getDrafts()->createDraft($useCase, Fixtures::admin()->id);

    // A value set outside a request is stored as plain IDs without a signature.
    $draft->setFieldValue('products', [$product->id]);
    mtmSave($draft);

    expect(fn() => Craft::$app->getDrafts()->applyDraft(Entry::find()->draftId($draft->draftId)->status(null)->one()))
        ->toThrow(\craft\errors\InvalidElementException::class)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);

    $resaved = Entry::find()->draftId($draft->draftId)->status(null)->one();
    mtmSubmit($resaved, 'products', [$product->id]);
    Craft::$app->getDrafts()->applyDraft(Entry::find()->draftId($draft->draftId)->status(null)->one());

    expect(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
});
