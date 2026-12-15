<?php

use craft\elements\Category;
use craft\elements\Entry;
use craft\helpers\Gql as GqlHelper;

it('relates Commerce products from a category', function() {
    $productA = mtmCommerceProduct();
    $productB = mtmCommerceProduct();
    $topic = mtmCategory();

    expect(mtmSubmit($topic, 'commerceProducts', [$productA->id, $productB->id]))->toBeTrue()
        ->and(mtmForwardIds($productA, 'productCategories'))->toBe([$topic->id])
        ->and(mtmForwardIds($productB, 'productCategories'))->toBe([$topic->id])
        ->and(mtmReverseIds($topic, 'commerceProducts'))->toEqualCanonicalizing([$productA->id, $productB->id]);

    expect(mtmSubmit(mtmFresh($topic), 'commerceProducts', [$productB->id]))->toBeTrue()
        ->and(mtmForwardIds($productA, 'productCategories'))->toBe([]);
});

it('only returns live Commerce products and counts them for :notempty:', function() {
    $withLive = mtmCategory();
    $withDisabled = mtmCategory();
    $live = mtmCommerceProduct(['productCategories' => [$withLive->id]]);
    $disabled = mtmCommerceProduct(['productCategories' => [$withDisabled->id]]);
    $disabled->enabled = false;
    mtmSave($disabled);

    expect(mtmReverseIds($withLive, 'commerceProducts'))->toBe([$live->id])
        ->and(mtmReverseIds($withDisabled, 'commerceProducts'))->toBe([])
        ->and(array_map('intval', Category::find()->id([$withLive->id, $withDisabled->id])->commerceProducts(':notempty:')->ids()))->toBe([$withLive->id]);
});

it('eager loads Commerce products and returns them through GraphQL', function() {
    $topic = mtmCategory();
    $product = mtmCommerceProduct(['productCategories' => [$topic->id]]);

    $eager = Category::find()->id($topic->id)->with(['commerceProducts'])->one();
    $result = Craft::$app->getGql()->executeQuery(GqlHelper::createFullAccessSchema(), sprintf('{ category(id: %d) { ... on topics_Category { commerceProducts { id } } } }', $topic->id));

    expect($eager->getFieldValue('commerceProducts')->ids()->all())->toBe([$product->id])
        ->and($result['errors'] ?? [])->toBe([])
        ->and($result['data']['category']['commerceProducts'])->toBe([['id' => (string)$product->id]]);
});

it('relates Verbb Events events from a use case', function() {
    $eventA = mtmEvent();
    $eventB = mtmEvent();
    $useCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'workshops', [$eventA->id, $eventB->id]))->toBeTrue()
        ->and(mtmForwardIds($eventA, 'eventUseCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($eventB, 'eventUseCases'))->toBe([$useCase->id])
        ->and(mtmReverseIds($useCase, 'workshops'))->toEqualCanonicalizing([$eventA->id, $eventB->id]);

    expect(mtmSubmit(mtmFresh($useCase), 'workshops', []))->toBeTrue()
        ->and(mtmForwardIds($eventA, 'eventUseCases'))->toBe([]);
});

it('only returns live events and eager loads them', function() {
    $useCase = mtmUseCase();
    $live = mtmEvent(['eventUseCases' => [$useCase->id]]);
    mtmEvent(['eventUseCases' => [$useCase->id]], ['postDate' => new DateTime('+1 week')]);

    $eager = Entry::find()->id($useCase->id)->with(['workshops'])->one();

    expect(mtmReverseIds($useCase, 'workshops'))->toBe([$live->id])
        ->and($eager->getFieldValue('workshops')->ids()->all())->toBe([$live->id])
        ->and(array_map('intval', Entry::find()->id($useCase->id)->workshops(':notempty:')->ids()))->toBe([$useCase->id]);
});

it('rejects elements of the wrong type for an integration source', function() {
    $topic = mtmCategory();

    expect(mtmSubmit($topic, 'commerceProducts', [mtmProduct()->id]))->toBeFalse()
        ->and($topic->getErrors('commerceProducts'))->not->toBeEmpty();
});

it('supports an element type registered through the relation source event', function() {
    $group = Craft::$app->getTags()->getTagGroupByHandle('labels');
    $tag = new \craft\elements\Tag(['groupId' => $group->id, 'title' => 'Label ' . \craft\helpers\StringHelper::randomString(6)]);
    mtmSave($tag);
    $useCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'labels', [$tag->id]))->toBeTrue()
        ->and(mtmForwardIds($tag, 'labelUseCases'))->toBe([$useCase->id])
        ->and(mtmReverseIds($useCase, 'labels'))->toBe([$tag->id])
        ->and(Entry::find()->id($useCase->id)->with(['labels'])->one()->getFieldValue('labels')->ids()->all())->toBe([$tag->id])
        ->and(array_map('intval', Entry::find()->id($useCase->id)->labels(':notempty:')->ids()))->toBe([$useCase->id]);
});
