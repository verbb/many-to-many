<?php

use craft\elements\Entry;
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
