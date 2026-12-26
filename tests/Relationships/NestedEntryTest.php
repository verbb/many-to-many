<?php

use craft\elements\Entry;
use craft\errors\InvalidElementException;
use Tests\Support\Fixtures;

/**
 * A page with one nested use case in its `blocks` Matrix field.
 */
function mtmPageWithUseCase(): array
{
    $page = mtmEntry('pages', 'page');
    $nested = new Entry([
        'fieldId' => Fixtures::field('blocks')->id,
        'ownerId' => $page->id,
        'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('useCase')->id,
        'title' => 'Nested use case',
    ]);
    mtmSave($nested);

    return [mtmFresh($page), mtmFresh($nested)];
}

function mtmNestedUseCaseOf(Entry $owner): Entry
{
    return Entry::find()
        ->fieldId(Fixtures::field('blocks')->id)
        ->ownerId($owner->id)
        ->drafts(null)
        ->provisionalDrafts(null)
        ->status(null)
        ->siteId($owner->siteId)
        ->one();
}

it('edits relations from a nested entry', function() {
    [, $nested] = mtmPageWithUseCase();
    $product = mtmProduct();

    expect(mtmSubmit($nested, 'products', [$product->id]))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$nested->id])
        ->and(mtmReverseIds($nested, 'products'))->toBe([$product->id]);
});

it('waits for the owner’s draft to be applied before changing relations from a nested entry', function() {
    [$page, $nested] = mtmPageWithUseCase();
    $product = mtmProduct();

    // Inline Matrix editing posts nested entry values through the owner draft's field.
    $pageDraft = Craft::$app->getDrafts()->createDraft($page, Fixtures::admin()->id);
    $pageDraft->setFieldValueFromRequest('blocks', [
        'sortOrder' => [$nested->id],
        'entries' => [
            $nested->id => [
                'type' => 'useCase',
                'enabled' => '1',
                'title' => $nested->title,
                'fields' => ['products' => ['add' => [(string)$product->id]]],
            ],
        ],
    ]);

    expect(Craft::$app->getElements()->saveElement($pageDraft))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);

    $nestedInDraft = mtmNestedUseCaseOf($pageDraft);

    expect(array_map(fn($element) => $element->id, $nestedInDraft->getFieldValue('products')))->toBe([$product->id]);

    Craft::$app->getDrafts()->applyDraft(Entry::find()->draftId($pageDraft->draftId)->status(null)->one());

    expect(mtmForwardIds($product, 'useCases'))->toBe([$nested->id])
        ->and(mtmReverseIds(mtmNestedUseCaseOf($page), 'products'))->toBe([$product->id]);
});

/**
 * What Craft's entry editor posts for a Matrix field. Entries are keyed by ID, or `new1` and so on for a new one.
 */
function mtmPostedBlocks(array $blocks, string $type = 'useCase'): array
{
    return [
        'sortOrder' => array_keys($blocks),
        'entries' => array_map(fn(array $fields) => ['type' => $type, 'enabled' => '1', 'title' => 'Nested', 'fields' => $fields], $blocks),
    ];
}

function mtmRelated(Entry ...$products): array
{
    return ['products' => ['add' => array_map(fn(Entry $product) => (string)$product->id, $products) ?: '']];
}

function mtmPost(Entry $owner, array $values): bool
{
    foreach ($values as $handle => $value) {
        $owner->setFieldValueFromRequest($handle, $value);
    }

    return Craft::$app->getElements()->saveElement($owner);
}

function mtmBlocksOf(Entry $owner, string $handle = 'blocks'): array
{
    return Entry::find()
        ->fieldId(Fixtures::field($handle)->id)
        ->ownerId($owner->id)
        ->drafts(null)
        ->provisionalDrafts(null)
        ->status(null)
        ->siteId($owner->siteId)
        ->all();
}

function mtmReloadPageDraft(Entry $draft): Entry
{
    return Entry::find()->draftId($draft->draftId)->status(null)->one();
}

function mtmPageDraft(Entry $page): Entry
{
    return mtmReloadPageDraft(Craft::$app->getDrafts()->createDraft($page, Craft::$app->getUser()->getId()));
}

function mtmApplyPageDraft(Entry $draft): Entry
{
    return mtmFresh(Craft::$app->getDrafts()->applyDraft(mtmReloadPageDraft($draft)));
}

function mtmPageAuthor(): \craft\elements\User
{
    $permissions = [];

    foreach (['pages', 'products'] as $section) {
        array_push($permissions, "viewentries:{{$section}}", "createentries:{{$section}}", "saveentries:{{$section}}", "viewpeerentries:{{$section}}", "savepeerentries:{{$section}}");
    }

    return mtmUserWithPermissions(['accesscp', ...$permissions]);
}

it('keeps the relations chosen in an entry added to an existing one', function() {
    [$page, $nested] = mtmPageWithUseCase();
    [$product, $other] = [mtmProduct(), mtmProduct()];
    $draft = mtmPageDraft($page);

    // The last one has nothing chosen, which mustn't stop the draft being applied
    expect(mtmPost($draft, ['blocks' => mtmPostedBlocks([$nested->id => [], 'new1' => mtmRelated($product, $other), 'new2' => []])]))->toBeTrue()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([])
        ->and(mtmReverseIds(mtmBlocksOf($draft)[1], 'products'))->toEqualCanonicalizing([$product->id, $other->id]);

    $blocks = mtmBlocksOf(mtmApplyPageDraft($draft));

    expect($blocks)->toHaveCount(3)
        ->and(mtmReverseIds($blocks[0], 'products'))->toBe([])
        ->and(mtmReverseIds($blocks[1], 'products'))->toEqualCanonicalizing([$product->id, $other->id])
        ->and(mtmReverseIds($blocks[2], 'products'))->toBe([])
        ->and(mtmForwardIds($product, 'useCases'))->toBe([$blocks[1]->id]);
});

it('keeps relations changed again after the entry was added', function() {
    [$page] = mtmPageWithUseCase();
    [$product, $other] = [mtmProduct(), mtmProduct()];
    $draft = mtmPageDraft($page);
    mtmPost($draft, ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($product)])]);

    // As an autosave does, by its ID from then on
    $added = mtmBlocksOf($draft)[0];
    $draft = mtmReloadPageDraft($draft);

    expect(mtmPost($draft, ['blocks' => mtmPostedBlocks([$added->id => mtmRelated($other)])]))->toBeTrue();

    $blocks = mtmBlocksOf(mtmApplyPageDraft($draft));

    expect(mtmReverseIds($blocks[0], 'products'))->toBe([$other->id])
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('keeps the relations of an added entry when it’s moved', function() {
    [$page, $nested] = mtmPageWithUseCase();
    $product = mtmProduct();
    $draft = mtmPageDraft($page);
    mtmPost($draft, ['blocks' => mtmPostedBlocks([$nested->id => [], 'new1' => mtmRelated($product)])]);

    // The draft has its own copy of the existing entry by now
    [$copy, $added] = mtmBlocksOf($draft);
    $draft = mtmReloadPageDraft($draft);

    expect(mtmPost($draft, ['blocks' => ['sortOrder' => [$added->id, $copy->id], 'entries' => []]]))->toBeTrue();

    $blocks = mtmBlocksOf(mtmApplyPageDraft($draft));

    expect($blocks)->toHaveCount(2)
        ->and($blocks[1]->id)->toBe($nested->id)
        ->and(mtmReverseIds($blocks[0], 'products'))->toBe([$product->id]);
});

it('keeps the relations chosen in an entry added to a new one', function() {
    $product = mtmProduct();
    $page = new Entry([
        'sectionId' => Craft::$app->getEntries()->getSectionByHandle('pages')->id,
        'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('page')->id,
        'title' => 'New page',
    ]);
    Craft::$app->getDrafts()->saveElementAsDraft($page, Fixtures::admin()->id);

    expect(mtmPost($page, ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($product)])]))->toBeTrue();

    $blocks = mtmBlocksOf(mtmApplyPageDraft($page));

    expect($blocks)->toHaveCount(1)
        ->and(mtmReverseIds($blocks[0], 'products'))->toBe([$product->id]);
});

it('keeps the relations chosen in an entry added two levels down', function() {
    $page = mtmEntry('pages', 'page');
    $draft = mtmPageDraft($page);
    [$first, $second] = [mtmProduct(), mtmProduct()];

    // A new entry in a new one
    expect(mtmPost($draft, ['groups' => mtmPostedBlocks(['new1' => ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($first)])]], 'group')]))->toBeTrue()
        ->and(mtmForwardIds($first, 'useCases'))->toBe([]);

    $page = mtmApplyPageDraft($draft);
    $group = mtmBlocksOf($page, 'groups')[0];
    $blocks = mtmBlocksOf($group);

    expect(mtmReverseIds($blocks[0], 'products'))->toBe([$first->id]);

    // And another in what's now an existing one
    $draft = mtmPageDraft($page);

    expect(mtmPost($draft, ['groups' => mtmPostedBlocks([$group->id => ['blocks' => mtmPostedBlocks([$blocks[0]->id => [], 'new1' => mtmRelated($second)])]], 'group')]))->toBeTrue()
        ->and(mtmForwardIds($second, 'useCases'))->toBe([]);

    $blocks = mtmBlocksOf(mtmBlocksOf(mtmApplyPageDraft($draft), 'groups')[0]);

    expect($blocks)->toHaveCount(2)
        ->and(mtmReverseIds($blocks[0], 'products'))->toBe([$first->id])
        ->and(mtmReverseIds($blocks[1], 'products'))->toBe([$second->id]);
});

it('doesn’t copy relations to a duplicated entry, or stop its owner being saved', function() {
    [$page, $nested] = mtmPageWithUseCase();
    [$product, $other] = [mtmProduct(), mtmProduct()];
    mtmSubmit($nested, 'products', [$product->id]);
    $draft = mtmPageDraft($page);
    mtmPost($draft, ['blocks' => mtmPostedBlocks([$nested->id => [], 'new1' => mtmRelated($other)])]);

    $draft = mtmReloadPageDraft($draft);

    foreach (mtmBlocksOf($draft) as $index => $block) {
        $duplicate = Craft::$app->getElements()->duplicateElement($block, ['primaryOwner' => $draft, 'owner' => $draft, 'sortOrder' => $index + 3]);

        expect(mtmReverseIds($duplicate, 'products'))->toBe([]);
    }

    $blocks = mtmBlocksOf(mtmApplyPageDraft($draft));

    expect($blocks)->toHaveCount(4)
        ->and(array_map(fn(Entry $block) => mtmReverseIds($block, 'products'), $blocks))->toBe([[$product->id], [$other->id], [], []]);
});

it('refuses relations in an added entry that its author can’t change', function() {
    $page = mtmEntry('pages', 'page');
    $product = mtmProduct();

    // Someone who can edit pages but not products
    mtmActAs(mtmUserWithPermissions(['accesscp', 'viewentries:{pages}', 'saveentries:{pages}', 'viewpeerentries:{pages}', 'savepeerentries:{pages}', 'viewentries:{products}', 'viewpeerentries:{products}']));
    $draft = mtmPageDraft($page);
    mtmPost($draft, ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($product)])]);

    expect(mtmForwardIds($product, 'useCases'))->toBe([]);

    // Even when it's published by someone who could have chosen it
    mtmActAs(Fixtures::admin());
    mtmApplyPageDraft($draft);

    expect(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('applies an added entry’s relations as its author, not the publisher', function() {
    $page = mtmEntry('pages', 'page');
    $product = mtmProduct();
    $author = mtmPageAuthor();
    mtmActAs($author);
    $draft = mtmPageDraft($page);

    expect(mtmPost($draft, ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($product)])]))->toBeTrue();

    mtmActAs(Fixtures::admin());
    Craft::$app->getUserPermissions()->saveUserPermissions($author->id, ['accesscp']);

    expect(fn() => mtmApplyPageDraft($draft))->toThrow(InvalidElementException::class)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('doesn’t apply an added entry’s relations when its owner’s draft is duplicated', function() {
    $page = mtmEntry('pages', 'page');
    $product = mtmProduct();
    mtmActAs(mtmPageAuthor());
    $draft = mtmPageDraft($page);
    mtmPost($draft, ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($product)])]);
    mtmActAs(Fixtures::admin());

    $copy = Craft::$app->getElements()->duplicateElement(mtmReloadPageDraft($draft), ['draftId' => null, 'isProvisionalDraft' => false]);

    expect(mtmBlocksOf($copy))->toHaveCount(1)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('needs relations from an older draft’s added entry to be saved again', function() {
    $page = mtmEntry('pages', 'page');
    $product = mtmProduct();
    $draft = mtmPageDraft($page);
    mtmPost($draft, ['blocks' => mtmPostedBlocks(['new1' => mtmRelated($product)])]);

    // They used to be stored as a list, without a signature
    $added = mtmBlocksOf($draft)[0];
    $key = $added->getFieldLayout()->getFieldByHandle('products')->layoutElement->uid;
    $rows = (new \craft\db\Query())->select(['id', 'content'])->from('{{%elements_sites}}')->where(['elementId' => $added->id])->all();

    foreach ($rows as $row) {
        $content = \craft\helpers\Json::decodeIfJson($row['content']);
        $content[$key] = [$product->id];
        Craft::$app->getDb()->createCommand()->update('{{%elements_sites}}', ['content' => $content], ['id' => $row['id']])->execute();
    }

    expect(fn() => mtmApplyPageDraft($draft))->toThrow(InvalidElementException::class);

    $draft = mtmReloadPageDraft($draft);

    expect(mtmPost($draft, ['blocks' => mtmPostedBlocks([$added->id => mtmRelated($product)])]))->toBeTrue()
        ->and(mtmReverseIds(mtmBlocksOf(mtmApplyPageDraft($draft))[0], 'products'))->toBe([$product->id]);
});
