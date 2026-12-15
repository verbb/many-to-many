<?php

declare(strict_types=1);

use craft\base\ElementInterface;
use craft\elements\Asset;
use craft\elements\Category;
use craft\elements\Entry;
use craft\elements\User;
use craft\helpers\StringHelper;
use Tests\Support\Fixtures;

/**
 * Creates and saves an entry, failing the test with Craft's errors if it doesn't save.
 */
function mtmEntry(string $section, string $type, ?string $title = null, array $attributes = [], array $fields = []): Entry
{
    $entries = Craft::$app->getEntries();
    $entry = new Entry([
        'sectionId' => $entries->getSectionByHandle($section)->id,
        'typeId' => $entries->getEntryTypeByHandle($type)->id,
        'title' => $title ?? ucfirst($type) . ' ' . StringHelper::randomString(6),
    ]);

    $authorId = $attributes['authorId'] ?? Fixtures::admin()->id;
    unset($attributes['authorId']);
    $entry->setAuthorIds([$authorId]);
    Craft::configure($entry, $attributes);
    $entry->setFieldValues($fields);

    mtmSave($entry);

    return $entry;
}

function mtmProduct(array $attributes = [], array $fields = [], string $type = 'product'): Entry
{
    return mtmEntry('products', $type, null, $attributes, $fields);
}

function mtmUseCase(array $attributes = []): Entry
{
    return mtmEntry('useCases', 'useCase', null, $attributes);
}

function mtmCategory(array $fields = []): Category
{
    $category = new Category([
        'groupId' => Craft::$app->getCategories()->getGroupByHandle('topics')->id,
        'title' => 'Topic ' . StringHelper::randomString(6),
    ]);
    $category->setFieldValues($fields);
    mtmSave($category);

    return $category;
}

function mtmUser(array $fields = []): User
{
    $handle = 'member-' . strtolower(StringHelper::randomString(8));
    $user = new User(['username' => $handle, 'email' => "$handle@example.test", 'active' => true, 'pending' => false]);
    $user->setFieldValues($fields);
    mtmSave($user);

    return $user;
}

function mtmAsset(): Asset
{
    $volume = Craft::$app->getVolumes()->getVolumeByHandle('images');
    $path = tempnam(sys_get_temp_dir(), 'mtm') . '.txt';
    file_put_contents($path, 'Many to Many test asset');

    $asset = new Asset([
        'tempFilePath' => $path,
        'filename' => 'asset-' . strtolower(StringHelper::randomString(8)) . '.txt',
        'newFolderId' => Craft::$app->getAssets()->getRootFolderByVolumeId($volume->id)->id,
        'volumeId' => $volume->id,
        'avoidFilenameConflicts' => true,
    ]);
    $asset->setScenario(Asset::SCENARIO_CREATE);
    mtmSave($asset);

    // Reload so later saves don't run the upload scenario again.
    return mtmFresh($asset);
}

function mtmSave(ElementInterface $element): void
{
    if (!Craft::$app->getElements()->saveElement($element)) {
        throw new RuntimeException(sprintf('Could not save %s: %s', $element::class, json_encode($element->getErrors())));
    }
}

/**
 * Simulates a control panel save of a Many to Many field, as Craft does with the posted `fields` namespace.
 */
function mtmSubmit(ElementInterface $target, string $handle, array $sourceIds): bool
{
    $target->setFieldValueFromRequest($handle, empty($sourceIds) ? '' : ['add' => array_map('strval', $sourceIds)]);

    return Craft::$app->getElements()->saveElement($target);
}

/**
 * Reloads an element from the database with any status, so assertions never see in-memory state.
 */
function mtmFresh(ElementInterface $element, ?int $siteId = null): ElementInterface
{
    return $element::find()
        ->id($element->id)
        ->siteId($siteId ?? $element->siteId)
        ->status(null)
        ->drafts(null)
        ->provisionalDrafts(null)
        ->one();
}

/**
 * IDs stored on a source element's native relation field, in their stored order and with any status.
 */
function mtmForwardIds(ElementInterface $source, string $handle): array
{
    return array_map('intval', mtmFresh($source)->getFieldValue($handle)->status(null)->ids());
}

/**
 * IDs the Many to Many field returns for a target element.
 */
function mtmReverseIds(ElementInterface $target, string $handle): array
{
    $value = mtmFresh($target)->getFieldValue($handle);

    return array_map(fn(ElementInterface $element) => (int)$element->id, is_array($value) ? $value : $value->all());
}

/**
 * Records the IDs of every canonical element saved while running the callback.
 */
function mtmCaptureSaves(callable $callback): array
{
    $saved = [];
    $handler = function(\craft\events\ElementEvent $event) use (&$saved) {
        if (!$event->element->getIsDraft() && !$event->element->getIsRevision()) {
            $saved[] = (int)$event->element->id;
        }
    };

    \yii\base\Event::on(\craft\services\Elements::class, \craft\services\Elements::EVENT_AFTER_SAVE_ELEMENT, $handler);

    try {
        $callback();
    } finally {
        \yii\base\Event::off(\craft\services\Elements::class, \craft\services\Elements::EVENT_AFTER_SAVE_ELEMENT, $handler);
    }

    return $saved;
}

/**
 * Creates an active user with explicit permissions. Section handles in `{handle}` placeholders become UIDs.
 */
function mtmUserWithPermissions(array $permissions, array $attributes = []): User
{
    $user = mtmUser();
    Craft::configure($user, $attributes);

    if ($attributes) {
        mtmSave($user);
    }

    $permissions = array_map(function(string $permission) {
        return preg_replace_callback('/\{(\w+)\}/', fn(array $match) => Craft::$app->getEntries()->getSectionByHandle($match[1])->uid, $permission);
    }, $permissions);

    Craft::$app->getUserPermissions()->saveUserPermissions($user->id, array_merge(Fixtures::sitePermissions(), $permissions));

    // Permissions are cached per user for the request.
    return User::find()->id($user->id)->status(null)->one();
}

function mtmActAs(?User $user): void
{
    Craft::$app->getUser()->setIdentity($user);
}

/**
 * Runs a callback as a control panel web request. Element chips and condition builders read request headers and
 * the response content type, which console requests don't have.
 */
function mtmInWebRequest(callable $callback): mixed
{
    $previousRequest = Craft::$app->get('request', false);
    $previousResponse = Craft::$app->get('response', false);
    Craft::$app->set('response', Craft::createObject(['class' => \craft\web\Response::class]));
    Craft::$app->set('request', Craft::createObject([
        'class' => \craft\web\Request::class,
        'isConsoleRequest' => false,
        'cookieValidationKey' => 'many-to-many-tests',
    ]));
    $view = Craft::$app->getView();
    $templateMode = $view->getTemplateMode();
    $view->setTemplateMode(\craft\web\View::TEMPLATE_MODE_CP);

    try {
        return $callback();
    } finally {
        $view->setTemplateMode($templateMode);
        Craft::$app->set('request', $previousRequest);
        Craft::$app->set('response', $previousResponse);
    }
}

function mtmInputHtml(ElementInterface $element, string $handle): string
{
    return mtmInWebRequest(function() use ($element, $handle) {
        $field = $element->getFieldLayout()->getFieldByHandle($handle);

        return $field->getInputHtml($element->getFieldValue($handle), $element);
    });
}

/**
 * Element IDs rendered as chips or cards in a field's input or preview HTML.
 */
function mtmRenderedIds(string $html): array
{
    preg_match_all('/data-id="(\d+)"/', $html, $matches);

    return array_values(array_unique(array_map('intval', $matches[1])));
}

function mtmCommerceProduct(array $fields = []): \craft\commerce\elements\Product
{
    $productType = \craft\commerce\Plugin::getInstance()->getProductTypes()->getProductTypeByHandle('wares');
    $product = new \craft\commerce\elements\Product([
        'typeId' => $productType->id,
        'title' => 'Ware ' . StringHelper::randomString(6),
    ]);
    $product->setVariants([new \craft\commerce\elements\Variant([
        'sku' => 'ware-' . strtolower(StringHelper::randomString(8)),
        'basePrice' => 10,
        'isDefault' => true,
    ])]);
    $product->setFieldValues($fields);
    mtmSave($product);

    return mtmFresh($product);
}

function mtmEvent(array $fields = [], array $attributes = []): \verbb\events\elements\Event
{
    $eventType = \verbb\events\Events::$plugin->getEventTypes()->getEventTypeByHandle('workshops');
    $event = new \verbb\events\elements\Event([
        'typeId' => $eventType->id,
        'title' => 'Workshop ' . StringHelper::randomString(6),
    ]);
    Craft::configure($event, $attributes);
    $event->setFieldValues($fields);
    mtmSave($event);

    return mtmFresh($event);
}

/**
 * Field layouts keep their own copies of fields, so a settings change needs fresh layouts within one process.
 */
function mtmRefreshLayouts(): void
{
    // `refreshFields()` keeps memoized layouts, so start the field and entry services afresh.
    Craft::$app->getFields()->refreshFields();
    Craft::$app->set('fields', \craft\services\Fields::class);
    Craft::$app->set('entries', \craft\services\Entries::class);
}
