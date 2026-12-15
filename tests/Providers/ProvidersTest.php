<?php

use craft\elements\Category;
use craft\elements\User;

it('relates users from a category through the Users provider', function() {
    $memberA = mtmUser();
    $memberB = mtmUser();
    $topic = mtmCategory();

    expect(mtmSubmit($topic, 'members', [$memberA->id, $memberB->id]))->toBeTrue()
        ->and(mtmForwardIds($memberA, 'topics'))->toBe([$topic->id])
        ->and(mtmForwardIds($memberB, 'topics'))->toBe([$topic->id])
        ->and(mtmReverseIds($topic, 'members'))->toEqualCanonicalizing([$memberA->id, $memberB->id]);

    expect(mtmSubmit(mtmFresh($topic), 'members', [$memberB->id]))->toBeTrue()
        ->and(mtmForwardIds($memberA, 'topics'))->toBe([]);
});

it('eager loads users related to categories', function() {
    $topic = mtmCategory();
    $member = mtmUser(['topics' => [$topic->id]]);

    $eager = Category::find()->id($topic->id)->with(['members'])->one();

    expect($eager->getFieldValue('members')->ids()->all())->toBe([$member->id])
        ->and(array_map('intval', Category::find()->id($topic->id)->members(':notempty:')->ids()))->toBe([$topic->id]);
});

it('relates categories from a product through the Categories provider', function() {
    $topicA = mtmCategory();
    $topicB = mtmCategory();
    $product = mtmProduct();

    expect(mtmSubmit($product, 'productTopics', [$topicA->id, $topicB->id]))->toBeTrue()
        ->and(mtmForwardIds($topicA, 'topicProducts'))->toBe([$product->id])
        ->and(mtmForwardIds($topicB, 'topicProducts'))->toBe([$product->id])
        ->and(mtmReverseIds($product, 'productTopics'))->toEqualCanonicalizing([$topicA->id, $topicB->id]);
});

it('relates products from an asset through an Entries source', function() {
    $asset = mtmAsset();
    $product = mtmProduct();

    expect(mtmSubmit($asset, 'usedInProducts', [$product->id]))->toBeTrue()
        ->and(mtmForwardIds($product, 'gallery'))->toBe([$asset->id])
        ->and(mtmReverseIds($asset, 'usedInProducts'))->toBe([$product->id]);
});

it('rejects users outside the linked source', function() {
    $topic = mtmCategory();
    $product = mtmProduct();

    expect(mtmSubmit($topic, 'members', [$product->id]))->toBeFalse()
        ->and($topic->getErrors('members'))->not->toBeEmpty();
});
