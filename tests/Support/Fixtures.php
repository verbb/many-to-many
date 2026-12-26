<?php

declare(strict_types=1);
namespace Tests\Support;

use Craft;
use craft\base\FieldInterface;
use craft\elements\Asset;
use craft\elements\Category;
use craft\elements\Entry;
use craft\elements\User;
use craft\enums\CmsEdition;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fields\Assets as AssetsField;
use craft\fields\Categories as CategoriesField;
use craft\fields\Entries as EntriesField;
use craft\fs\Local;
use craft\models\CategoryGroup;
use craft\models\CategoryGroup_SiteSettings;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use craft\models\Site;
use craft\models\Volume;
use RuntimeException;
use verbb\manytomany\fields\ManyToManyField;

/**
 * Builds the structural fixtures (sites, sections, fields, groups, volume and users) once per test run.
 *
 * Every invocation of `ddev test` starts from a fresh database, so this only needs to be idempotent within a
 * run. Tests create their own elements on top of this structure and assert only against what they created.
 *
 * Relationship pairs:
 * - Products own `useCases` (Entries). Use cases edit it from the other side through `products`, plus
 *   `productsLimited` (max 1) and `productsTyped` (only the `product` entry type).
 * - Products also own `gallery` (Assets). Assets in the `images` volume edit it through `usedInProducts`.
 * - Users own `topics` (Categories). Topic categories edit it through `members`.
 * - Topic categories own `topicProducts` (Entries). Products edit it through `productTopics`.
 * - The `accessory` product type has no `useCases` field, to prove layout checks.
 */
class Fixtures
{
    public const SECONDARY_SITE = 'manyToManySecondary';
    public const EDITOR = 'mtm-editor';

    private static bool $built = false;

    public static function ensure(): void
    {
        if (self::$built || Craft::$app->getEntries()->getSectionByHandle('useCases')) {
            self::$built = true;

            return;
        }

        Craft::$app->setEdition(CmsEdition::Pro);

        $secondarySite = self::_site();

        // Forward relation fields first, so the Many to Many fields can reference their UIDs.
        $useCasesField = self::_saveField(new EntriesField(['name' => 'Use Cases', 'handle' => 'useCases', 'sources' => '*']));
        $galleryField = self::_saveField(new AssetsField(['name' => 'Gallery', 'handle' => 'gallery', 'sources' => '*']));
        $topicsField = self::_saveField(new CategoriesField(['name' => 'Topics', 'handle' => 'topics', 'sources' => '*', 'branchLimit' => null]));
        $topicProductsField = self::_saveField(new EntriesField(['name' => 'Topic Products', 'handle' => 'topicProducts', 'sources' => '*']));

        $siteIds = [Craft::$app->getSites()->getPrimarySite()->id, $secondarySite->id];

        // Products and their entry types.
        $productType = self::_entryType('Product', 'product');
        $bundleType = self::_entryType('Bundle', 'bundle');
        $accessoryType = self::_entryType('Accessory', 'accessory');
        $products = self::_section('Products', 'products', [$productType, $bundleType, $accessoryType], $siteIds);

        $topicGroup = self::_categoryGroup('Topics', 'topics', $siteIds);
        $volume = self::_volume();

        $productsField = self::_saveField(new ManyToManyField([
            'name' => 'Products',
            'handle' => 'products',
            'sourceElementType' => Entry::class,
            'source' => ['type' => 'section', 'value' => $products->uid],
            'singleField' => $useCasesField->uid,
        ]));
        $productsLimitedField = self::_saveField(new ManyToManyField([
            'name' => 'Products Limited',
            'handle' => 'productsLimited',
            'sourceElementType' => Entry::class,
            'source' => ['type' => 'section', 'value' => $products->uid],
            'singleField' => $useCasesField->uid,
            'maxRelations' => 1,
        ]));
        $productsTypedField = self::_saveField(new ManyToManyField([
            'name' => 'Products Typed',
            'handle' => 'productsTyped',
            'sourceElementType' => Entry::class,
            'source' => ['type' => 'section', 'value' => $products->uid],
            'singleField' => $useCasesField->uid,
            'entryTypes' => [$productType->uid],
        ]));
        $usedInProductsField = self::_saveField(new ManyToManyField([
            'name' => 'Used In Products',
            'handle' => 'usedInProducts',
            'sourceElementType' => Entry::class,
            'source' => ['type' => 'section', 'value' => $products->uid],
            'singleField' => $galleryField->uid,
        ]));
        $membersField = self::_saveField(new ManyToManyField([
            'name' => 'Members',
            'handle' => 'members',
            'sourceElementType' => User::class,
            'source' => ['type' => 'userGroup', 'value' => '*'],
            'singleField' => $topicsField->uid,
        ]));
        $productTopicsField = self::_saveField(new ManyToManyField([
            'name' => 'Product Topics',
            'handle' => 'productTopics',
            'sourceElementType' => Category::class,
            'source' => ['type' => 'categoryGroup', 'value' => $topicGroup->uid],
            'singleField' => $topicProductsField->uid,
        ]));

        // Layouts, now that every field exists.
        self::_setEntryTypeFields($productType, [$useCasesField, $galleryField, $productTopicsField]);
        self::_setEntryTypeFields($bundleType, [$useCasesField]);
        self::_setEntryTypeFields($accessoryType, []);

        $useCaseType = self::_entryType('Use Case', 'useCase');
        self::_section('Use Cases', 'useCases', [$useCaseType], $siteIds);

        [$categoryProductsField, $useCaseEventsField] = self::_integrations($siteIds);

        self::_setLayout(Category::class, [$membersField, $topicProductsField, $categoryProductsField], function(FieldLayout $layout) use ($topicGroup) {
            $topicGroup->setFieldLayout($layout);
            self::_assert(Craft::$app->getCategories()->saveGroup($topicGroup), $topicGroup);
        });
        self::_setLayout(Asset::class, [$usedInProductsField], function(FieldLayout $layout) use ($volume) {
            $volume->setFieldLayout($layout);
            self::_assert(Craft::$app->getVolumes()->saveVolume($volume), $volume);
        });
        self::_setLayout(User::class, [$topicsField], function(FieldLayout $layout) {
            self::_assert(Craft::$app->getUsers()->saveLayout($layout), $layout);
        });

        $useCaseLabelsField = self::_customSourceFixtures();

        self::_setEntryTypeFields($useCaseType, [$productsField, $productsLimitedField, $productsTypedField, $useCaseEventsField, $useCaseLabelsField]);

        // Pages nest use cases in a Matrix field, so Many to Many runs on nested entries and their owner's drafts.
        $blocksField = self::_saveField(new \craft\fields\Matrix([
            'name' => 'Blocks',
            'handle' => 'blocks',
            'entryTypes' => [$useCaseType],
            'propagationMethod' => \craft\enums\PropagationMethod::All,
        ]));
        $pageType = self::_entryType('Page', 'page');
        // Groups nest them one level deeper.
        $groupType = self::_entryType('Group', 'group');
        self::_setEntryTypeFields($groupType, [$blocksField]);
        $groupsField = self::_saveField(new \craft\fields\Matrix([
            'name' => 'Groups',
            'handle' => 'groups',
            'entryTypes' => [$groupType],
            'propagationMethod' => \craft\enums\PropagationMethod::All,
        ]));
        self::_setEntryTypeFields($pageType, [$blocksField, $groupsField]);
        self::_section('Pages', 'pages', [$pageType], $siteIds);
        self::_editor($products);

        self::$built = true;
    }

    public static function admin(): User
    {
        return User::find()->admin(true)->one() ?? throw new RuntimeException('Missing the admin user.');
    }

    public static function editor(): User
    {
        return User::find()->username(self::EDITOR)->one() ?? throw new RuntimeException('Missing the editor user.');
    }

    public static function secondarySite(): Site
    {
        return Craft::$app->getSites()->getSiteByHandle(self::SECONDARY_SITE) ?? throw new RuntimeException('Missing the secondary site.');
    }

    /**
     * Multi-site installs also check `editSite` before any element permission.
     */
    public static function sitePermissions(): array
    {
        return array_map(fn(Site $site) => "editsite:$site->uid", Craft::$app->getSites()->getAllSites(true));
    }

    public static function field(string $handle): FieldInterface
    {
        return Craft::$app->getFields()->getFieldByHandle($handle) ?? throw new RuntimeException("Missing the $handle field.");
    }


    // Private Methods
    // =========================================================================

    /**
     * Commerce products own `productCategories`, edited from topics through `commerceProducts` (#16). Events own
     * `eventUseCases`, edited from use cases through `workshops` (#29).
     */
    private static function _integrations(array $siteIds): array
    {
        $productCategoriesField = self::_saveField(new CategoriesField(['name' => 'Product Categories', 'handle' => 'productCategories', 'sources' => '*', 'branchLimit' => null]));
        $eventUseCasesField = self::_saveField(new EntriesField(['name' => 'Event Use Cases', 'handle' => 'eventUseCases', 'sources' => '*']));

        $productType = new \craft\commerce\models\ProductType([
            'name' => 'Wares',
            'handle' => 'wares',
            'hasVariantTitleField' => false,
            'skuFormat' => '{product.slug}-{id}',
        ]);
        // Both plugins expect site settings keyed by site ID.
        $productType->setSiteSettings(array_combine($siteIds, array_map(fn(int $siteId) => new \craft\commerce\models\ProductTypeSite([
            'siteId' => $siteId,
            'hasUrls' => false,
        ]), $siteIds)));
        $productType->getBehavior('productFieldLayout')->setFieldLayout(self::_layout(\craft\commerce\elements\Product::class, [$productCategoriesField], [new \craft\commerce\fieldlayoutelements\ProductTitleField()]));
        self::_assert(\craft\commerce\Plugin::getInstance()->getProductTypes()->saveProductType($productType), $productType);

        $eventType = new \verbb\events\models\EventType(['name' => 'Workshops', 'handle' => 'workshops']);
        $eventType->setSiteSettings(array_combine($siteIds, array_map(fn(int $siteId) => new \verbb\events\models\EventTypeSite([
            'siteId' => $siteId,
            'hasUrls' => false,
        ]), $siteIds)));
        $eventType->getBehavior('eventFieldLayout')->setFieldLayout(self::_layout(\verbb\events\elements\Event::class, [$eventUseCasesField], [new \verbb\events\fieldlayoutelements\EventTitleField()]));
        self::_assert(\verbb\events\Events::$plugin->getEventTypes()->saveEventType($eventType), $eventType);

        $commerceProductsField = self::_saveField(new ManyToManyField([
            'name' => 'Commerce Products',
            'handle' => 'commerceProducts',
            'sourceElementType' => \craft\commerce\elements\Product::class,
            'source' => ['type' => 'productType', 'value' => $productType->uid],
            'singleField' => $productCategoriesField->uid,
        ]));
        $eventsField = self::_saveField(new ManyToManyField([
            'name' => 'Workshops',
            'handle' => 'workshops',
            'sourceElementType' => \verbb\events\elements\Event::class,
            'source' => ['type' => 'eventType', 'value' => $eventType->uid],
            'singleField' => $eventUseCasesField->uid,
        ]));

        return [$commerceProductsField, $eventsField];
    }

    /**
     * Tags own `labelUseCases`, edited from use cases through `labels`, using the test-only `TagSource`.
     */
    private static function _customSourceFixtures(): FieldInterface
    {
        $labelUseCasesField = self::_saveField(new EntriesField(['name' => 'Label Use Cases', 'handle' => 'labelUseCases', 'sources' => '*']));

        $group = new \craft\models\TagGroup(['name' => 'Labels', 'handle' => 'labels']);
        $group->setFieldLayout(self::_layout(\craft\elements\Tag::class, [$labelUseCasesField]));
        self::_assert(Craft::$app->getTags()->saveTagGroup($group), $group);

        return self::_saveField(new ManyToManyField([
            'name' => 'Labels',
            'handle' => 'labels',
            'sourceElementType' => \craft\elements\Tag::class,
            'source' => ['type' => 'tagGroup', 'value' => $group->uid],
            'singleField' => $labelUseCasesField->uid,
        ]));
    }

    private static function _layout(string $elementType, array $fields, array $nativeElements = []): FieldLayout
    {
        $layout = new FieldLayout(['type' => $elementType]);
        $tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
        $tab->setElements(array_merge($nativeElements, array_map(fn(FieldInterface $field) => new CustomField($field), $fields)));
        $layout->setTabs([$tab]);

        return $layout;
    }

    private static function _site(): Site
    {
        $sites = Craft::$app->getSites();
        $primary = $sites->getPrimarySite();
        $site = new Site([
            'groupId' => $primary->groupId,
            'name' => 'Secondary',
            'handle' => self::SECONDARY_SITE,
            'language' => 'en-AU',
            'hasUrls' => false,
            'baseUrl' => '',
        ]);

        self::_assert($sites->saveSite($site), $site);

        // Craft caches site lists with and without disabled sites. Refresh both so propagation sees the new site.
        $sites->refreshSites();
        Craft::$app->getIsMultiSite(true);
        Craft::$app->getIsMultiSite(true, true);

        return $site;
    }

    private static function _saveField(FieldInterface $field): FieldInterface
    {
        self::_assert(Craft::$app->getFields()->saveField($field), $field);

        return $field;
    }

    private static function _entryType(string $name, string $handle): EntryType
    {
        $entryType = new EntryType(['name' => $name, 'handle' => $handle]);
        self::_assert(Craft::$app->getEntries()->saveEntryType($entryType), $entryType);

        return $entryType;
    }

    private static function _setEntryTypeFields(EntryType $entryType, array $fields): void
    {
        $layout = new FieldLayout(['type' => Entry::class]);
        $tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
        $tab->setElements(array_merge([new EntryTitleField()], array_map(fn(FieldInterface $field) => new CustomField($field), $fields)));
        $layout->setTabs([$tab]);
        $entryType->setFieldLayout($layout);

        self::_assert(Craft::$app->getEntries()->saveEntryType($entryType), $entryType);
    }

    private static function _setLayout(string $elementType, array $fields, callable $save): void
    {
        $layout = new FieldLayout(['type' => $elementType]);
        $tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
        $tab->setElements(array_map(fn(FieldInterface $field) => new CustomField($field), $fields));
        $layout->setTabs([$tab]);

        $save($layout);
    }

    private static function _section(string $name, string $handle, array $entryTypes, array $siteIds): Section
    {
        $section = new Section([
            'name' => $name,
            'handle' => $handle,
            'type' => Section::TYPE_CHANNEL,
            'propagationMethod' => Section::PROPAGATION_METHOD_ALL,
            'siteSettings' => array_map(fn(int $siteId) => new Section_SiteSettings([
                'siteId' => $siteId,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]), $siteIds),
        ]);
        $section->setEntryTypes($entryTypes);

        self::_assert(Craft::$app->getEntries()->saveSection($section), $section);

        return $section;
    }

    private static function _categoryGroup(string $name, string $handle, array $siteIds): CategoryGroup
    {
        $group = new CategoryGroup(['name' => $name, 'handle' => $handle]);
        $group->setSiteSettings(array_map(fn(int $siteId) => new CategoryGroup_SiteSettings([
            'siteId' => $siteId,
            'hasUrls' => false,
        ]), $siteIds));

        self::_assert(Craft::$app->getCategories()->saveGroup($group), $group);

        return $group;
    }

    private static function _volume(): Volume
    {
        $fs = new Local(['name' => 'Images', 'handle' => 'images', 'path' => '@storage/test-volumes/images', 'hasUrls' => false]);
        self::_assert(Craft::$app->getFs()->saveFilesystem($fs), $fs);

        $volume = new Volume(['name' => 'Images', 'handle' => 'images', 'fsHandle' => 'images']);
        self::_assert(Craft::$app->getVolumes()->saveVolume($volume), $volume);

        return $volume;
    }

    private static function _editor(Section $products): void
    {
        $useCases = Craft::$app->getEntries()->getSectionByHandle('useCases');
        $user = new User(['username' => self::EDITOR, 'email' => 'mtm-editor@example.test', 'active' => true, 'pending' => false]);
        self::_assert(Craft::$app->getElements()->saveElement($user), $user);

        // Full rights on use cases. On products the editor can view and save their own entries only, so products
        // authored by someone else are hidden from them.
        Craft::$app->getUserPermissions()->saveUserPermissions($user->id, [
            ...self::sitePermissions(),
            'accesscp',
            "viewentries:$useCases->uid",
            "createentries:$useCases->uid",
            "saveentries:$useCases->uid",
            "viewpeerentries:$useCases->uid",
            "savepeerentries:$useCases->uid",
            "viewentries:$products->uid",
            "createentries:$products->uid",
            "saveentries:$products->uid",
        ]);
    }

    private static function _assert(bool $saved, object $model): void
    {
        if ($saved) {
            return;
        }

        $errors = method_exists($model, 'getErrors') ? json_encode($model->getErrors()) : '';

        throw new RuntimeException(sprintf('Could not save %s fixture. %s', $model::class, $errors));
    }
}
