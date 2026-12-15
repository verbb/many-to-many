<?php

use craft\elements\Entry;
use craft\errors\InvalidElementException;
use Tests\Support\Fixtures;

function mtmDraft(Entry $canonical, ?int $creatorId = null): Entry
{
    return Craft::$app->getDrafts()->createDraft($canonical, $creatorId ?? Craft::$app->getUser()->getId());
}

function mtmReloadDraft(Entry $draft): Entry
{
    return Entry::find()->draftId($draft->draftId)->siteId($draft->siteId)->status(null)->one();
}

function mtmDraftAuthor(): \craft\elements\User
{
    return mtmUserWithPermissions([
        'accesscp',
        'viewentries:{useCases}', 'saveentries:{useCases}', 'viewpeerentries:{useCases}', 'savepeerentries:{useCases}', 'viewpeerentrydrafts:{useCases}', 'savepeerentrydrafts:{useCases}',
        'viewentries:{products}', 'saveentries:{products}', 'viewpeerentries:{products}', 'savepeerentries:{products}',
    ]);
}

it('does not change source elements when a draft is saved', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $draft = mtmDraft($useCase);

    expect(mtmSubmit($draft, 'products', [$product->id]))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([])
        ->and(mtmReverseIds($useCase, 'products'))->toBe([]);
});

it('shows the draft selection when the draft is reopened', function() {
    $product = mtmProduct();
    $draft = mtmDraft(mtmUseCase());
    mtmSubmit($draft, 'products', [$product->id]);

    $reloaded = mtmReloadDraft($draft);

    expect(array_map(fn($element) => $element->id, $reloaded->getFieldValue('products')))->toBe([$product->id]);
});

it('writes the draft selection when the draft is applied', function() {
    $kept = mtmProduct();
    $removed = mtmProduct();
    $added = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$kept->id, $removed->id]);

    $draft = mtmDraft(mtmFresh($useCase));
    mtmSubmit($draft, 'products', [$kept->id, $added->id]);
    Craft::$app->getDrafts()->applyDraft(mtmReloadDraft($draft));

    expect(mtmForwardIds($kept, 'useCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($removed, 'useCases'))->toBe([])
        ->and(mtmForwardIds($added, 'useCases'))->toBe([$useCase->id]);
});

it('writes the selection when an unpublished draft is first saved as an entry', function() {
    $product = mtmProduct();
    $entry = new Entry([
        'sectionId' => Craft::$app->getEntries()->getSectionByHandle('useCases')->id,
        'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('useCase')->id,
        'title' => 'Unpublished use case',
    ]);
    Craft::$app->getDrafts()->saveElementAsDraft($entry, Fixtures::admin()->id);
    mtmSubmit($entry, 'products', [$product->id]);

    $applied = Craft::$app->getDrafts()->applyDraft(mtmReloadDraft($entry));

    expect(mtmForwardIds($product, 'useCases'))->toBe([$applied->id]);
});

it('leaves source elements unchanged when a draft is discarded', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $draft = mtmDraft($useCase);
    mtmSubmit($draft, 'products', [$product->id]);

    Craft::$app->getElements()->deleteElement($draft, true);

    expect(mtmForwardIds($product, 'useCases'))->toBe([])
        ->and(mtmReverseIds($useCase, 'products'))->toBe([]);
});

it('authorizes a draft application as the draft author, not the publisher', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $author = mtmDraftAuthor();
    mtmActAs($author);
    $draft = mtmDraft($useCase);
    mtmSubmit($draft, 'products', [$product->id]);

    mtmActAs(Fixtures::admin());
    Craft::$app->getUserPermissions()->saveUserPermissions($author->id, ['accesscp']);

    expect(fn() => Craft::$app->getDrafts()->applyDraft(mtmReloadDraft($draft)))->toThrow(InvalidElementException::class)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('rejects a draft application once the draft author is suspended', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $author = mtmDraftAuthor();
    mtmActAs($author);
    $draft = mtmDraft($useCase);
    mtmSubmit($draft, 'products', [$product->id]);

    mtmActAs(Fixtures::admin());
    Craft::$app->getUsers()->suspendUser($author);

    expect(fn() => Craft::$app->getDrafts()->applyDraft(mtmReloadDraft($draft)))->toThrow(InvalidElementException::class)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('rejects a draft whose stored IDs no longer match their signature', function() {
    $signed = mtmProduct();
    $other = mtmProduct();
    $draft = mtmDraft(mtmUseCase());
    mtmSubmit($draft, 'products', [$signed->id]);

    $reloaded = mtmReloadDraft($draft);
    $field = $reloaded->getFieldLayout()->getFieldByHandle('products');
    $stored = $field->serializeValueForDb($reloaded->getFieldValue('products'), $reloaded);

    expect($stored['ids'] ?? null)->toBe([$signed->id])
        ->and($stored['authorization'] ?? null)->toBeString();

    $tampered = mtmReloadDraft($draft);
    $tampered->setFieldValue('products', ['ids' => [$other->id], 'authorization' => $stored['authorization']]);

    expect(fn() => Craft::$app->getDrafts()->applyDraft($tampered))->toThrow(InvalidElementException::class)
        ->and(mtmForwardIds($other, 'useCases'))->toBe([]);
});

it('rejects a signature copied from another draft', function() {
    $product = mtmProduct();
    $source = mtmDraft(mtmUseCase());
    mtmSubmit($source, 'products', [$product->id]);
    $reloaded = mtmReloadDraft($source);
    $stored = $reloaded->getFieldLayout()->getFieldByHandle('products')->serializeValueForDb($reloaded->getFieldValue('products'), $reloaded);

    $targetUseCase = mtmUseCase();
    $copied = mtmDraft($targetUseCase);
    $copied->setFieldValue('products', $stored);
    $copied->title .= ' edited';
    mtmSave($copied);

    expect(fn() => Craft::$app->getDrafts()->applyDraft(mtmReloadDraft($copied)))->toThrow(InvalidElementException::class)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('keeps the selection stored on a revision', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    mtmSubmit($useCase, 'products', [$product->id]);
    $revisionId = Craft::$app->getRevisions()->createRevision(mtmFresh($useCase), Fixtures::admin()->id);
    $revision = Entry::find()->id($revisionId)->revisions()->status(null)->one();

    expect(array_map(fn($element) => $element->id, $revision->getFieldValue('products')))->toBe([$product->id]);
});
