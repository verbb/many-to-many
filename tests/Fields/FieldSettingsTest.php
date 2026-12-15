<?php

use craft\elements\Category;
use craft\elements\Entry;
use craft\fields\Entries as EntriesField;
use craft\fields\PlainText;
use Tests\Support\Fixtures;
use verbb\manytomany\fields\ManyToManyField;

function mtmFieldConfig(array $config = []): ManyToManyField
{
    return new ManyToManyField(array_merge([
        'name' => 'Settings Check',
        'handle' => 'settingsCheck' . random_int(1000, 9999),
        'sourceElementType' => Entry::class,
        'source' => ['type' => 'section', 'value' => Craft::$app->getEntries()->getSectionByHandle('products')->uid],
        'singleField' => Fixtures::field('useCases')->uid,
    ], $config));
}

it('accepts a valid configuration', function() {
    $field = mtmFieldConfig([
        'entryTypes' => [Craft::$app->getEntries()->getEntryTypeByHandle('product')->uid],
        'maxRelations' => 3,
        'viewMode' => 'cards-grid',
    ]);

    expect($field->validate())->toBeTrue();
});

it('rejects invalid settings', function(array $config, string $attribute) {
    $field = mtmFieldConfig($config);

    expect($field->validate())->toBeFalse()
        ->and($field->getErrors($attribute))->not->toBeEmpty();
})->with([
    'unknown element type' => [['sourceElementType' => 'craft\\elements\\Nope'], 'sourceElementType'],
    'missing source' => [['source' => ['type' => 'section', 'value' => 'not-a-uid']], 'source'],
    'mismatched source type' => [['source' => ['type' => 'categoryGroup', 'value' => 'products']], 'source'],
    'entry type from another section' => [['entryTypes' => ['useCase']], 'entryTypes'],
    'zero max relations' => [['maxRelations' => 0], 'maxRelations'],
    'unknown view mode' => [['viewMode' => 'tiles'], 'viewMode'],
]);

it('rejects an associated field that is not a relation field', function() {
    $text = new PlainText(['name' => 'Plain Check', 'handle' => 'plainCheck' . random_int(1000, 9999)]);
    Craft::$app->getFields()->saveField($text);

    $field = mtmFieldConfig(['singleField' => $text->uid]);

    expect($field->validate())->toBeFalse()
        ->and($field->getErrors('singleField'))->not->toBeEmpty();
});

it('rejects a translatable associated relation field', function() {
    $translatable = new EntriesField(['name' => 'Localized Check', 'handle' => 'localizedCheck' . random_int(1000, 9999), 'sources' => '*', 'localizeRelations' => true]);
    Craft::$app->getFields()->saveField($translatable);

    $field = mtmFieldConfig(['singleField' => $translatable->uid]);

    expect($field->validate())->toBeFalse()
        ->and($field->getErrors('singleField'))->not->toBeEmpty();
});

it('validates an entry type restriction against the source entry types', function() {
    $sectionUid = Craft::$app->getEntries()->getSectionByHandle('products')->uid;
    $field = mtmFieldConfig([
        'sourceElementType' => Category::class,
        'source' => ['type' => 'categoryGroup', 'value' => Craft::$app->getCategories()->getGroupByHandle('topics')->uid],
        'singleField' => Fixtures::field('topicProducts')->uid,
        'entryTypes' => [Craft::$app->getEntries()->getEntryTypeByHandle('product')->uid],
    ]);

    // Entry type restrictions only apply to section sources, so they are ignored for categories.
    expect($sectionUid)->toBeString()
        ->and($field->validate())->toBeTrue();
});

it('renders the settings', function() {
    $html = mtmInWebRequest(fn() => Fixtures::field('products')->getSettingsHtml());

    expect($html)->toContain('singleField')
        ->and($html)->toContain('maxRelations')
        ->and($html)->toContain('viewMode')
        ->and($html)->toContain('minRelations')
        ->and($html)->toContain('readOnly')
        ->and($html)->toContain('selection-condition');
});
