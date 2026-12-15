<?php

use Tests\Support\Fixtures;

it('lets an editor relate source elements they can save', function() {
    mtmActAs(Fixtures::editor());
    $own = mtmProduct(['authorId' => Fixtures::editor()->id]);
    $useCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'products', [$own->id]))->toBeTrue()
        ->and(mtmForwardIds($own, 'useCases'))->toBe([$useCase->id]);
});

it('rejects a source element the editor cannot view, with a generic error', function() {
    $hidden = mtmProduct();
    mtmActAs(Fixtures::editor());
    $useCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'products', [$hidden->id]))->toBeFalse()
        ->and($useCase->getErrors('products'))->toBe(['One or more selected elements are invalid.'])
        ->and(mtmForwardIds($hidden, 'useCases'))->toBe([]);
});

it('rejects a mixed selection rather than saving the permitted part', function() {
    $hidden = mtmProduct();
    mtmActAs(Fixtures::editor());
    $own = mtmProduct(['authorId' => Fixtures::editor()->id]);
    $useCase = mtmUseCase();

    expect(mtmSubmit($useCase, 'products', [$own->id, $hidden->id]))->toBeFalse()
        ->and($useCase->getFieldValue('products'))->toBe([])
        ->and(mtmForwardIds($own, 'useCases'))->toBe([])
        ->and(mtmForwardIds($hidden, 'useCases'))->toBe([]);
});

it('rejects a source element the editor can view but not save', function() {
    $product = mtmProduct();
    $viewer = mtmUserWithPermissions([
        'accesscp',
        'viewentries:{useCases}', 'saveentries:{useCases}', 'viewpeerentries:{useCases}', 'savepeerentries:{useCases}',
        'viewentries:{products}', 'viewpeerentries:{products}',
    ]);
    $useCase = mtmUseCase();
    mtmActAs($viewer);

    expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeFalse()
        ->and($useCase->getErrors('products'))->toBe(['You are not authorized to update the selected elements.'])
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('preserves relations the editor cannot see when saving their selection', function() {
    $useCase = mtmUseCase();
    $hidden = mtmProduct([], ['useCases' => [$useCase->id]]);
    $own = mtmProduct(['authorId' => Fixtures::editor()->id], ['useCases' => [$useCase->id]]);
    mtmActAs(Fixtures::editor());

    expect(mtmSubmit(mtmFresh($useCase), 'products', []))->toBeTrue()
        ->and(mtmForwardIds($hidden, 'useCases'))->toBe([$useCase->id])
        ->and(mtmForwardIds($own, 'useCases'))->toBe([]);
});

it('omits elements the editor cannot view from the input and previews', function() {
    $useCase = mtmUseCase();
    $hidden = mtmProduct([], ['useCases' => [$useCase->id]]);
    $own = mtmProduct(['authorId' => Fixtures::editor()->id], ['useCases' => [$useCase->id]]);
    mtmActAs(Fixtures::editor());
    $useCase = mtmFresh($useCase);
    $field = Fixtures::field('products');

    expect(mtmRenderedIds(mtmInputHtml($useCase, 'products')))->toBe([$own->id])
        ->and(mtmRenderedIds($field->getPreviewHtml($useCase->getFieldValue('products'), $useCase)))->toBe([$own->id]);
});

it('shows disabled source elements in the input for editors who can view them', function() {
    $useCase = mtmUseCase();
    $disabled = mtmProduct(['enabled' => false], ['useCases' => [$useCase->id]]);

    expect(mtmRenderedIds(mtmInputHtml(mtmFresh($useCase), 'products')))->toBe([$disabled->id]);
});

it('rejects a selection without a signed-in user, but accepts an empty one', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    mtmActAs(null);

    expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeFalse()
        ->and(mtmForwardIds($product, 'useCases'))->toBe([])
        ->and(mtmSubmit(mtmFresh($useCase), 'products', []))->toBeTrue();
});

it('doesn’t apply another author’s signed draft selection when their draft is duplicated', function() {
    $product = mtmProduct();
    $author = mtmUserWithPermissions([
        'accesscp',
        'viewentries:{useCases}', 'createentries:{useCases}', 'saveentries:{useCases}', 'viewpeerentries:{useCases}', 'savepeerentries:{useCases}',
        'viewentries:{products}', 'saveentries:{products}', 'viewpeerentries:{products}', 'savepeerentries:{products}',
    ]);
    mtmActAs($author);
    $entry = new \craft\elements\Entry([
        'sectionId' => Craft::$app->getEntries()->getSectionByHandle('useCases')->id,
        'typeId' => Craft::$app->getEntries()->getEntryTypeByHandle('useCase')->id,
        'title' => 'Someone else’s draft',
    ]);
    Craft::$app->getDrafts()->saveElementAsDraft($entry, $author->id);
    mtmSubmit($entry, 'products', [$product->id]);

    mtmActAs(Fixtures::admin());
    $draft = \craft\elements\Entry::find()->draftId($entry->draftId)->status(null)->one();
    $duplicate = Craft::$app->getElements()->duplicateElement($draft, ['draftId' => null, 'isProvisionalDraft' => false]);

    expect($duplicate->id)->not->toBe($draft->id)
        ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
});

it('only returns related elements an authenticated GraphQL user can view', function() {
    $useCase = mtmUseCase();
    $hidden = mtmProduct([], ['useCases' => [$useCase->id]]);
    $own = mtmProduct(['authorId' => Fixtures::editor()->id], ['useCases' => [$useCase->id]]);
    $schema = \craft\helpers\Gql::createFullAccessSchema();
    $schema->user = Fixtures::editor();
    $query = sprintf('{ entry(id: %d) { ... on useCase_Entry { products { id } } } }', $useCase->id);

    $result = Craft::$app->getGql()->executeQuery($schema, $query);
    $tokenResult = Craft::$app->getGql()->executeQuery(\craft\helpers\Gql::createFullAccessSchema(), $query);

    expect($result['errors'] ?? [])->toBe([])
        ->and(array_column($result['data']['entry']['products'], 'id'))->toBe([(string)$own->id])
        ->and(array_column($tokenResult['data']['entry']['products'], 'id'))->toEqualCanonicalizing([(string)$hidden->id, (string)$own->id]);
});
