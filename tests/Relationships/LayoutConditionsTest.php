<?php

use craft\elements\Entry;
use craft\elements\User;
use craft\elements\conditions\users\AdminConditionRule;
use craft\fieldlayoutelements\CustomField;
use Tests\Support\Fixtures;

/**
 * Runs the callback with conditions on the `useCases` field in the product entry type's layout, then removes them.
 * User conditions only match admins, so the limited editor fails them. The element condition matches no product.
 */
function mtmWithAssociatedFieldConditions(array $conditions, callable $callback): void
{
    $set = function(array $values) {
        $entryType = Craft::$app->getEntries()->getEntryTypeByHandle('product');
        $layout = $entryType->getFieldLayout();

        foreach ($layout->getCustomFieldElements() as $layoutElement) {
            if ($layoutElement->getField()->handle === 'useCases') {
                foreach ($values as $setter => $value) {
                    $layoutElement->$setter($value);
                }
            }
        }

        $entryType->setFieldLayout($layout);
        expect(Craft::$app->getEntries()->saveEntryType($entryType))->toBeTrue();
        mtmRefreshLayouts();
    };

    $adminsOnly = function(string $conditionClass): array {
        $condition = Craft::$app->getConditions()->createCondition(['class' => $conditionClass]);
        $rule = new AdminConditionRule();
        $rule->value = true;
        $condition->addConditionRule($rule);

        return $condition->getConfig();
    };

    // An entry condition no product matches, for the element-based case.
    $neverMatches = function(): array {
        $condition = Craft::$app->getConditions()->createCondition(['class' => \craft\elements\conditions\entries\EntryCondition::class]);
        $rule = new \craft\elements\conditions\SlugConditionRule();
        $rule->operator = '=';
        $rule->value = 'no-product-has-this-slug';
        $condition->addConditionRule($rule);

        return $condition->getConfig();
    };

    $values = [];

    foreach ($conditions as $setter) {
        $values[$setter] = $setter === 'setElementCondition'
            ? $neverMatches()
            : $adminsOnly(\craft\elements\conditions\users\UserCondition::class);
    }

    $set($values);

    try {
        $callback();
    } finally {
        $set(array_fill_keys(array_keys($values), null));
    }
}

function mtmProductEditor(): User
{
    return mtmUserWithPermissions([
        'accesscp',
        'viewentries:{useCases}', 'createentries:{useCases}', 'saveentries:{useCases}', 'viewpeerentries:{useCases}', 'savepeerentries:{useCases}', 'viewpeerentrydrafts:{useCases}', 'savepeerentrydrafts:{useCases}',
        'viewentries:{products}', 'saveentries:{products}', 'viewpeerentries:{products}', 'savepeerentries:{products}',
    ]);
}

it('rejects a change when the associated field’s edit condition excludes the editor', function() {
    mtmWithAssociatedFieldConditions(['setEditCondition'], function() {
        $product = mtmProduct();
        $useCase = mtmUseCase();
        mtmActAs(mtmProductEditor());

        expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeFalse()
            ->and($useCase->getErrors('products'))->toBe(['You are not authorized to update the selected elements.'])
            ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
    });
});

it('rejects a change when the associated field is hidden from the editor', function() {
    mtmWithAssociatedFieldConditions(['setUserCondition'], function() {
        $useCase = mtmUseCase();
        $product = mtmProduct([], ['useCases' => [$useCase->id]]);
        mtmActAs(mtmProductEditor());

        expect(mtmSubmit(mtmFresh($useCase), 'products', []))->toBeFalse()
            ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
    });
});

it('allows people the conditions match', function() {
    mtmWithAssociatedFieldConditions(['setEditCondition', 'setUserCondition'], function() {
        $product = mtmProduct();
        $useCase = mtmUseCase();
        mtmActAs(Fixtures::admin());

        expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeTrue()
            ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
    });
});

it('doesn’t apply element-based conditions on the associated field', function() {
    // This element condition never matches, so it would block every change if it were applied.
    mtmWithAssociatedFieldConditions(['setElementCondition'], function() {
        $product = mtmProduct();
        $useCase = mtmUseCase();
        mtmActAs(mtmProductEditor());

        expect(mtmSubmit($useCase, 'products', [$product->id]))->toBeTrue()
            ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
    });
});

it('checks the conditions against the draft author when a draft is applied', function() {
    $product = mtmProduct();
    $useCase = mtmUseCase();
    $author = mtmProductEditor();
    mtmActAs($author);
    $draft = Craft::$app->getDrafts()->createDraft($useCase, $author->id);
    mtmSubmit($draft, 'products', [$product->id]);

    mtmWithAssociatedFieldConditions(['setEditCondition'], function() use ($draft, $product) {
        mtmActAs(Fixtures::admin());

        expect(fn() => Craft::$app->getDrafts()->applyDraft(Entry::find()->draftId($draft->draftId)->status(null)->one()))
            ->toThrow(\craft\errors\InvalidElementException::class)
            ->and(mtmForwardIds($product, 'useCases'))->toBe([]);
    });
});

it('lets trusted console code change a field with user conditions', function() {
    mtmWithAssociatedFieldConditions(['setEditCondition'], function() {
        $product = mtmProduct();
        $useCase = mtmUseCase();
        mtmActAs(null);
        $useCase->setFieldValue('products', [$product->id]);

        expect(Craft::$app->getElements()->saveElement($useCase))->toBeTrue()
            ->and(mtmForwardIds($product, 'useCases'))->toBe([$useCase->id]);
    });
});
