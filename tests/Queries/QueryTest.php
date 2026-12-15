<?php

use craft\elements\Entry;
use craft\helpers\Gql as GqlHelper;
use Tests\Support\Fixtures;

function mtmRelatedUseCases(int $count): array
{
    $useCases = [];

    for ($i = 0; $i < $count; $i++) {
        $useCases[] = mtmUseCase();
    }

    return $useCases;
}

it('returns the same elements in the same order lazily and eager loaded', function() {
    [$first, $second] = mtmRelatedUseCases(2);
    $productA = mtmProduct([], ['useCases' => [$first->id, $second->id]]);
    $productB = mtmProduct([], ['useCases' => [$first->id]]);
    mtmProduct(['enabled' => false], ['useCases' => [$first->id]]);

    $lazy = array_map(fn($element) => $element->id, mtmFresh($first)->getFieldValue('products'));
    $eager = Entry::find()->id([$first->id, $second->id])->with(['products'])->fixedOrder()->all();

    expect($eager[0]->getFieldValue('products')->ids()->all())->toBe($lazy)
        ->and($lazy)->toEqualCanonicalizing([$productA->id, $productB->id])
        ->and($eager[1]->getFieldValue('products')->ids()->all())->toBe([$productA->id]);
});

it('eager loads elements for the queried site', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$useCase->id]]);
    $siteId = Fixtures::secondarySite()->id;

    $eager = Entry::find()->id($useCase->id)->siteId($siteId)->with(['products'])->one();
    $related = $eager->getFieldValue('products')->all();

    expect(array_map(fn($element) => $element->id, $related))->toBe([$product->id])
        ->and($related[0]->siteId)->toBe($siteId);
});

it('matches :empty: and :notempty: against live source elements only', function() {
    $related = mtmUseCase();
    $onlyDisabled = mtmUseCase();
    $onlyDraft = mtmUseCase();
    $unrelated = mtmUseCase();
    mtmProduct([], ['useCases' => [$related->id]]);
    mtmProduct(['enabled' => false], ['useCases' => [$onlyDisabled->id]]);
    $draftOwner = mtmProduct();
    $draft = Craft::$app->getDrafts()->createDraft($draftOwner, Fixtures::admin()->id);
    $draft->setFieldValue('useCases', [$onlyDraft->id]);
    mtmSave($draft);

    $ids = [$related->id, $onlyDisabled->id, $onlyDraft->id, $unrelated->id];
    $notEmpty = Entry::find()->id($ids)->products(':notempty:')->ids();
    $empty = Entry::find()->id($ids)->products(':empty:')->ids();

    expect(array_map('intval', $notEmpty))->toBe([$related->id])
        ->and(array_map('intval', $empty))->toEqualCanonicalizing([$onlyDisabled->id, $onlyDraft->id, $unrelated->id]);
});

it('matches the relatedTo() query a template would use', function() {
    $useCase = mtmUseCase();
    $products = [mtmProduct([], ['useCases' => [$useCase->id]]), mtmProduct([], ['useCases' => [$useCase->id]])];

    $relatedTo = Entry::find()->section('products')->relatedTo(['targetElement' => $useCase, 'field' => 'useCases'])->ids();

    expect(mtmReverseIds($useCase, 'products'))->toEqualCanonicalizing(array_map('intval', $relatedTo))
        ->and(array_map('intval', $relatedTo))->toEqualCanonicalizing(array_map(fn($product) => $product->id, $products));
});

it('returns the related elements through GraphQL', function() {
    $useCase = mtmUseCase();
    $product = mtmProduct([], ['useCases' => [$useCase->id]]);
    $schema = GqlHelper::createFullAccessSchema();

    $result = Craft::$app->getGql()->executeQuery($schema, sprintf('{ entry(id: %d) { ... on useCase_Entry { products { id title } } } }', $useCase->id));

    expect($result['errors'] ?? [])->toBe([])
        ->and($result['data']['entry']['products'])->toBe([['id' => (string)$product->id, 'title' => $product->title]]);
});

it('applies GraphQL arguments to the related elements', function() {
    $useCase = mtmUseCase();
    $match = mtmProduct([], ['useCases' => [$useCase->id]]);
    mtmProduct([], ['useCases' => [$useCase->id]]);
    $schema = GqlHelper::createFullAccessSchema();

    $result = Craft::$app->getGql()->executeQuery($schema, sprintf('{ entry(id: %d) { ... on useCase_Entry { products(id: %d) { id } } } }', $useCase->id, $match->id));

    expect($result['errors'] ?? [])->toBe([])
        ->and($result['data']['entry']['products'])->toBe([['id' => (string)$match->id]]);
});
