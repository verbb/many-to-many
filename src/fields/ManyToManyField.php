<?php
namespace verbb\manytomany\fields;

use verbb\manytomany\ManyToMany;
use verbb\manytomany\base\RelationSourceInterface;
use verbb\manytomany\helpers\DraftAuthorization;

use Craft;
use craft\base\EagerLoadingFieldInterface;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\base\NestedElementInterface;
use craft\base\PreviewableFieldInterface;
use craft\base\SortableFieldInterface;
use craft\db\Table;
use craft\elements\conditions\ElementCondition;
use craft\elements\conditions\ElementConditionInterface;
use craft\elements\ElementCollection;
use craft\elements\Entry;
use craft\fields\BaseRelationField;
use craft\helpers\ArrayHelper;
use craft\helpers\Cp;
use craft\helpers\ElementHelper;
use craft\helpers\Gql as GqlHelper;
use craft\helpers\Html;
use craft\helpers\StringHelper;
use craft\models\Section;
use craft\services\Gql as GqlService;

use yii\db\Expression;
use yii\db\Schema;

use WeakMap;

use GraphQL\Type\Definition\Type;

class ManyToManyField extends Field implements EagerLoadingFieldInterface, PreviewableFieldInterface, SortableFieldInterface
{
    // Constants
    // =========================================================================

    // Clones and resaves report every field as dirty, which would make stale stored IDs look like a value set in
    // code. No field can have this handle, so it is only ever "dirty" in that every-field state.
    private const DIRTY_PROBE_HANDLE = '__manytomany-probe';

    // Display orders for the related elements. Relations have no order of their own on this side.
    public const SORT_DEFAULT = 'default';
    public const SORT_TITLE = 'title';
    public const SORT_NEWEST = 'newest';
    public const SORT_OLDEST = 'oldest';



    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('manytomany', 'Many to Many');
    }

    public static function icon(): string
    {
        return '@verbb/manytomany/icon-mask.svg';
    }

    public static function dbType(): array|string|null
    {
        return Schema::TYPE_JSON;
    }

    public static function defaultSelectionLabel(): string
    {
        return Craft::t('app', 'Add an entry');
    }

    public static function valueType(): string
    {
        return sprintf('%s[]', ElementInterface::class);
    }

    /**
     * Whether an element is a working copy whose selection is stored until it's applied, rather than written to
     * the source elements straight away. That covers drafts (including unpublished ones), the derivative copies
     * Craft makes of nested elements while their owner is a draft, and nested elements added to a draft.
     */
    public static function isWorkingCopy(ElementInterface $element): bool
    {
        return $element->getIsDraft() || ($element->getIsDerivative() && !$element->getIsRevision()) || self::isNewInDraft($element);
    }

    /**
     * Whether a nested element was added to a draft of an existing element, such as a new Matrix entry. Craft copies it
     * to a new element when the draft is applied, so relations saved for this one would be left behind.
     *
     * An unpublished draft keeps its nested elements when it's published, so theirs aren't included.
     */
    public static function isNewInDraft(ElementInterface $element): bool
    {
        if (!$element instanceof NestedElementInterface || $element->getIsDraft() || $element->getIsDerivative()) {
            return false;
        }

        $owner = $element->getPrimaryOwner();

        return $owner && !$owner->getIsRevision() && ($owner->getIsDerivative() || self::isNewInDraft($owner));
    }

    public static function queryCondition(
        array $instances,
        mixed $value,
        array &$params,
    ): array|string|Expression|false|null {
        if (!is_array($value)) {
            $value = [$value];
        }

        // Support :empty: / :notempty: against the inverse relations table
        if (!isset($value[0]) || !in_array($value[0], [':notempty:', ':empty:', 'not :empty:'], true)) {
            return false;
        }

        $emptyCondition = array_shift($value);
        $existsConditions = [];

        foreach ($instances as $field) {
            /** @var self $field */
            $exists = static::existsQueryCondition($field);

            if ($exists !== null) {
                $existsConditions[] = $exists;
            }
        }

        if (empty($existsConditions)) {
            return false;
        }

        $exists = count($existsConditions) === 1 ? $existsConditions[0] : array_merge(['or'], $existsConditions);

        if (in_array($emptyCondition, [':notempty:', 'not :empty:'], true)) {
            return $exists;
        }

        return ['not', $exists];
    }


    // Properties
    // =========================================================================

    public array $source = [];
    public string $sourceElementType = Entry::class;
    public array $entryTypes = [];
    public ?string $singleField = null;
    public ?string $selectionLabel = null;
    public ?int $minRelations = null;
    public ?int $maxRelations = null;
    public string $viewMode = BaseRelationField::VIEW_MODE_LIST;
    public bool $readOnly = false;
    public bool $allowSelfRelations = false;
    public bool $showSearchInput = true;
    public string $sortBy = self::SORT_DEFAULT;

    private array|ElementConditionInterface|null $_selectionCondition = null;

    private ?WeakMap $_submittedSelections = null;
    private ?WeakMap $_programmaticSelections = null;
    private ?WeakMap $_preparedChanges = null;
    private ?WeakMap $_storedAuthorizations = null;


    // Public Methods
    // =========================================================================

    public function __construct($config = [])
    {
        // Remove unused settings
        unset($config['rawValue']);

        parent::__construct($config);
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if ($element && is_array($value) && $this->_acceptsProgrammaticValue($element, $value)) {
            return $this->_normalizeProgrammaticValue($value, $element);
        }

        // Already a list of elements (eager-loaded or set programmatically)
        if (is_array($value) && !array_key_exists('add', $value) && !array_key_exists('delete', $value)) {
            if (empty($value) || reset($value) instanceof ElementInterface) {
                return array_values($value);
            }
        }

        $authorization = null;

        if ($element && self::isWorkingCopy($element) && is_array($value) && array_key_exists('ids', $value)) {
            $sourceIdsValid = true;
            $sourceIds = $this->normalizeSourceIds($value['ids'], $sourceIdsValid);
            $token = is_string($value['authorization'] ?? null) ? $value['authorization'] : null;
            $keys = array_keys($value);
            sort($keys);

            if ($sourceIdsValid && $token !== null && $keys === ['authorization', 'ids']) {
                $authorization = DraftAuthorization::validate($this, $element, $sourceIds, $token);
            }

            $this->_storedAuthorizations ??= new WeakMap();
            $this->_storedAuthorizations[$element] = $authorization;
            $value = $sourceIds;
        }

        $sourceValue = $this->source['value'] ?? null;
        $adapter = $this->getSourceAdapter();

        if (!$element || !$sourceValue || !$this->singleField || !$adapter) {
            return [];
        }

        $fieldId = Craft::$app->getFields()->getFieldByUid($this->singleField)?->id;

        if (!$fieldId || !$adapter->sourceExists($sourceValue)) {
            return [];
        }

        // Drafts and revisions retain their own selection in element content. Canonical values continue to
        // reflect the live inverse relations so changes made from either side never leave a stale public value.
        if ((self::isWorkingCopy($element) || $element->getIsRevision()) && is_array($value)) {
            return $adapter->findElements($this->normalizeSourceIds($value), $element, $sourceValue);
        }

        return $this->_sortElements($adapter->findRelatedElements($element, $sourceValue, $fieldId));
    }

    public function getSelectionCondition(): ?ElementConditionInterface
    {
        if ($this->_selectionCondition !== null && !$this->_selectionCondition instanceof ElementConditionInterface) {
            $condition = Craft::$app->getConditions()->createCondition($this->_selectionCondition);
            $this->_selectionCondition = $condition instanceof ElementConditionInterface && $condition->getConditionRules() ? $condition : null;
        }

        return $this->_selectionCondition;
    }

    public function setSelectionCondition(mixed $condition): void
    {
        if ($condition instanceof ElementConditionInterface && !$condition->getConditionRules()) {
            $condition = null;
        }

        // Resolved lazily, as Craft does for relation fields, to avoid recursion while fields are loading.
        $this->_selectionCondition = $condition ?: null;
    }

    public function getSettings(): array
    {
        $settings = parent::getSettings();

        if ($condition = $this->getSelectionCondition()) {
            $settings['selectionCondition'] = $condition->getConfig();
        }

        return $settings;
    }

    public function getSortOption(): array
    {
        $associatedFieldId = $this->singleField ? (int)Craft::$app->getFields()->getFieldByUid($this->singleField)?->id : 0;

        // Sort by the number of canonical source elements relating to each element through the associated field.
        $count = sprintf(
            '(SELECT COUNT(*) FROM %s [[mtm_relations]] INNER JOIN %s [[mtm_elements]] ON [[mtm_elements.id]] = [[mtm_relations.sourceId]] WHERE [[mtm_relations.fieldId]] = %d AND [[mtm_relations.targetId]] = [[elements.id]] AND [[mtm_elements.dateDeleted]] IS NULL AND [[mtm_elements.draftId]] IS NULL AND [[mtm_elements.revisionId]] IS NULL)',
            Table::RELATIONS,
            Table::ELEMENTS,
            $associatedFieldId,
        );

        return [
            'label' => Craft::t('site', $this->name),
            // A plain SQL string, which Craft's element index appends the sort direction to.
            'orderBy' => $count,
            'attribute' => "field:$this->uid",
        ];
    }

    public function normalizeValueFromRequest(mixed $value, ?ElementInterface $element): mixed
    {
        // Read-only fields display the relationship but never change it from a form submission.
        if (!$element || $this->readOnly) {
            return $this->normalizeValue(null, $element);
        }

        $valid = is_array($value) || $value === null || $value === '';
        $sourceIdsValid = true;
        $sourceIds = $this->normalizeSourceIds(is_array($value) ? ($value['add'] ?? []) : [], $sourceIdsValid);
        $sourceValue = $this->source['value'] ?? '';
        $adapter = $this->getSourceAdapter();
        $sourceExists = $adapter !== null && $adapter->sourceExists($sourceValue);
        $resolvedElements = $sourceExists
            ? $adapter->findElements($sourceIds, $element, $sourceValue)
            : [];
        $elements = $this->_viewableElements($resolvedElements);
        $selectionIsValid = $valid &&
            $sourceIdsValid &&
            count($sourceIds) === count($resolvedElements) &&
            count($resolvedElements) === count($elements);

        $selectionElements = [];

        if ($selectionIsValid && $sourceExists) {
            foreach (array_merge($elements, $this->_hiddenExistingElements($element, $adapter, $sourceValue)) as $selectedElement) {
                $selectionElements[$selectedElement->id] = $selectedElement;
            }
        }

        $this->_submittedSelections ??= new WeakMap();
        $this->_submittedSelections[$element] = [
            'ids' => array_keys($selectionElements),
            'valid' => $selectionIsValid,
            'authorization' => $this->_authorizationForIds($element, array_keys($selectionElements)),
        ];

        // Hidden existing relations remain server-side for serialization, then presentation filters them again.
        return array_values($selectionElements);
    }

    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if ($value instanceof ElementCollection) {
            $value = $value->all();
        }

        if (!is_array($value)) {
            return [];
        }

        return $this->normalizeSourceIds(array_map(
            fn(mixed $item) => $item instanceof ElementInterface ? $item->id : $item,
            $value,
        ));
    }

    public function serializeValueForDb(mixed $value, ElementInterface $element): mixed
    {
        $ids = $this->serializeValue($value, $element);

        if (!self::isWorkingCopy($element)) {
            return $ids;
        }

        $selection = $this->_submittedSelections[$element] ?? null;
        $authorization = is_array($selection) && $selection['ids'] === $ids
            ? ($selection['authorization'] ?? null)
            : $this->_authorizationForIds($element, $ids);

        if (!is_string($authorization)) {
            return $ids;
        }

        return [
            'ids' => $ids,
            'authorization' => $authorization,
        ];
    }

    public function beforeElementSave(ElementInterface $element, bool $isNew): bool
    {
        if ($this->_preparedChanges !== null && isset($this->_preparedChanges[$element])) {
            unset($this->_preparedChanges[$element]);
        }

        if (!parent::beforeElementSave($element, $isNew)) {
            return false;
        }

        if (self::isWorkingCopy($element)) {
            $selection = $this->_submittedSelections[$element] ?? null;

            if ($selection === null && $element->duplicateOf && self::isNewInDraft($element) && !$this->_isCopiedWithOwner($element)) {
                // Relations aren't copied when someone duplicates an element, and an unsigned one couldn't be applied
                $element->setFieldValue($this->handle, []);

                return true;
            }

            if ($selection === null) {
                return true;
            }

            if (!$this->_selectionIsValid($element, $selection)) {
                return false;
            }

            if (is_string($selection['authorization'] ?? null)) {
                return true;
            }

            // The signature is for this element, which might not have been saved yet
            $element->uid ??= StringHelper::UUID();

            $user = Craft::$app->getUser()->getIdentity();
            $changes = ManyToMany::$plugin->getRelations()->prepareRelationshipChanges($this, $element, $selection['ids'], $user);

            if ($changes === null) {
                return false;
            }

            if ($user) {
                $selection['authorization'] = $this->_createDraftAuthorization($element, $selection['ids'], $user->id);
                $this->_submittedSelections[$element] = $selection;
            }

            return true;
        }

        if ($element->getIsRevision()) {
            return true;
        }

        $service = ManyToMany::$plugin->getRelations();
        $draftChanges = $service->getDraftApplicationChanges($this, $element);

        if (
            $draftChanges === null &&
            // Applying a draft, or updating an element from its nested derivative copy, carries the stored selection.
            // Only the working copy's own canonical element qualifies, so duplicating someone's draft into a new
            // element can't apply their signed selection to it.
            $this->_isUpdatingFromWorkingCopy($element) &&
            $element->isFieldDirty($this->handle)
        ) {
            if (!$this->prepareDraftApplication($element->duplicateOf)) {
                return false;
            }

            $draftChanges = $service->getDraftApplicationChanges($this, $element);
        }

        $isAppliedFromDraft = $this->_isAppliedFromDraft($element);

        if (
            $draftChanges === null &&
            $isAppliedFromDraft &&
            $this->serializeValue($element->duplicateOf->getFieldValue($this->handle), $element->duplicateOf)
        ) {
            if (!$this->prepareDraftApplication($element->duplicateOf)) {
                $element->addErrors([$this->handle => $element->duplicateOf->getErrors($this->handle)]);

                return false;
            }

            $draftChanges = $service->getDraftApplicationChanges($this, $element);
        }

        if ($draftChanges !== null && $element->duplicateOf && !$isAppliedFromDraft && !$this->_isUpdatingFromWorkingCopy($element)) {
            $draftChanges = null;
        }

        if ($draftChanges !== null) {
            $this->_preparedChanges ??= new WeakMap();
            $this->_preparedChanges[$element] = $draftChanges;

            return true;
        }

        $selection = $this->_submittedSelections[$element] ?? null;
        $trusted = false;

        if ($selection !== null) {
            unset($this->_submittedSelections[$element]);
        } elseif ($element->isFieldDirty($this->handle)) {
            // A value set with `setFieldValue()` is only normalized when something reads it, so read it now.
            $element->getFieldValue($this->handle);
            $selection = $this->_programmaticSelections[$element] ?? null;
            unset($this->_programmaticSelections[$element]);
            $trusted = $selection !== null && ManyToMany::$plugin->getRelations()->isTrustedContext();
        }

        if ($selection === null) {
            return true;
        }

        if (!$this->_selectionIsValid($element, $selection)) {
            return false;
        }

        $changes = ManyToMany::$plugin->getRelations()->prepareRelationshipChanges($this, $element, $selection['ids'], null, $trusted);

        if ($changes === null) {
            return false;
        }

        $this->_preparedChanges ??= new WeakMap();
        $this->_preparedChanges[$element] = $changes;

        return true;
    }

    public function getAuthorizationIdentity(): string
    {
        if (isset($this->layoutElement->uid)) {
            return $this->layoutElement->uid;
        }

        return $this->uid ?? $this->handle;
    }

    public function prepareDraftApplication(ElementInterface $draft): bool
    {
        $value = $draft->getFieldValue($this->handle);
        $ids = $this->serializeValue($value, $draft);
        $authorization = $this->_storedAuthorizations[$draft] ?? null;

        if (!is_array($authorization) || $authorization['ids'] !== $ids) {
            return $this->_addDraftAuthorizationError($draft);
        }

        $user = Craft::$app->getUsers()->getUserById($authorization['actorId']);

        if (!$user || $user->getStatus() !== $user::STATUS_ACTIVE) {
            return $this->_addDraftAuthorizationError($draft);
        }

        $changes = ManyToMany::$plugin->getRelations()->prepareRelationshipChanges($this, $draft, $ids, $user);

        if ($changes === null) {
            return false;
        }

        ManyToMany::$plugin->getRelations()->registerDraftApplication($this, $draft, $changes);

        return true;
    }

    public function validateSource(string $attribute): void
    {
        $sourceValue = $this->source['value'] ?? null;
        $adapter = $this->getSourceAdapter();

        if (
            !$adapter ||
            !$sourceValue ||
            ($this->source['type'] ?? null) !== $adapter->sourceType() ||
            !$adapter->sourceExists($sourceValue)
        ) {
            $this->addError($attribute, Craft::t('manytomany', 'Select a valid linked source.'));
        }
    }

    public function validateAssociatedField(string $attribute): void
    {
        $field = $this->singleField ? Craft::$app->getFields()->getFieldByUid($this->singleField) : null;

        $targetElementType = $field instanceof BaseRelationField ? $field::elementType() : null;

        if (!$field instanceof BaseRelationField || !$targetElementType || !ManyToMany::$plugin->getRelationSources()->getSourceByElementType($targetElementType) || $field->getIsTranslatable(null)) {
            $this->addError($attribute, Craft::t('manytomany', 'Select a non-translatable relation field for a supported element type.'));
        }
    }

    public function validateEntryTypes(string $attribute): void
    {
        if ($this->sourceElementType !== Entry::class || empty($this->entryTypes)) {
            return;
        }

        $sourceValue = $this->source['value'] ?? null;
        $section = $sourceValue ? Craft::$app->getEntries()->getSectionByUid($sourceValue) : null;

        if (!$section) {
            return;
        }

        $sectionEntryTypeUids = array_map(fn($entryType) => $entryType->uid, $section->getEntryTypes());

        if (!empty(array_diff($this->entryTypes, $sectionEntryTypeUids))) {
            $this->addError($attribute, Craft::t('manytomany', 'Select entry types that belong to the linked section.'));
        }
    }

    public function getAllowedEntryTypeIds(Section $section): array
    {
        if (empty($this->entryTypes)) {
            return [];
        }

        $selectedEntryTypes = array_flip($this->entryTypes);
        $entryTypeIds = [];

        foreach ($section->getEntryTypes() as $entryType) {
            if (isset($selectedEntryTypes[$entryType->uid])) {
                $entryTypeIds[] = $entryType->id;
            }
        }

        return $entryTypeIds;
    }

    public function getSourceAdapter(): ?RelationSourceInterface
    {
        return ManyToMany::$plugin->getRelationSources()->getSourceByElementType($this->sourceElementType);
    }

    public function getSettingsHtml(): string
    {
        $entryTypes = [];
        $fields = [];
        $sourceTypes = [];
        $sourceTypeOptions = [];

        foreach (ManyToMany::$plugin->getRelationSources()->getAllSources() as $elementType => $adapter) {
            $sourceTypeOptions[$elementType] = $adapter->label();
            $sourceTypes[$elementType] = [
                'label' => $adapter->label(),
                'sourceType' => $adapter->sourceType(),
                'sourceLabel' => $adapter->sourceLabel(),
                'sourceInstructions' => $adapter->sourceInstructions(),
                'options' => $adapter->sourceOptions(),
                'defaultSelectionLabel' => $adapter->defaultSelectionLabel(),
            ];
        }

        foreach (Craft::$app->getEntries()->getAllSections() as $section) {
            foreach ($section->getEntryTypes() as $entryType) {
                $entryTypes[$entryType->uid] ??= [
                    'name' => $entryType->name,
                    'sectionUids' => [],
                ];
                $entryTypes[$entryType->uid]['sectionUids'][] = $section->uid;
            }
        }

        $entryTypeOptions = [];

        foreach ($entryTypes as $entryTypeUid => $entryType) {
            $entryTypeOptions[] = [
                'label' => $entryType['name'],
                'value' => $entryTypeUid,
                'data' => [
                    'sections' => implode(',', $entryType['sectionUids']),
                ],
            ];
        }

        // The inverse relationship must be stored by a non-translatable relation field that targets a core element type.
        foreach (Craft::$app->getFields()->getAllFields() as $field) {
            $targetElementType = $field instanceof BaseRelationField ? $field::elementType() : null;

            if ($field instanceof BaseRelationField && $targetElementType && ManyToMany::$plugin->getRelationSources()->getSourceByElementType($targetElementType) && !$field->getIsTranslatable(null)) {
                $fields[$field->uid] = sprintf('%s — %s', $field->name, $field::displayName());
            }
        }

        if (empty($this->source)) {
            $this->source = ['type' => 'section', 'value' => ''];
        }

        $selectionConditionHtml = null;
        $sourceElementType = $this->sourceElementType;

        if (class_exists($sourceElementType) && is_subclass_of($sourceElementType, ElementInterface::class)) {
            $condition = $this->getSelectionCondition() ?? $sourceElementType::createCondition();
            $condition->mainTag = 'div';
            $condition->id = 'selection-condition';
            $condition->name = 'selectionCondition';
            $condition->forProjectConfig = true;
            $condition->queryParams[] = 'site';
            $selectionConditionHtml = $condition->getBuilderHtml();
        }

        return Craft::$app->getView()->renderTemplate('manytomany/field/settings', [
            'selectionConditionHtml' => $selectionConditionHtml,
            'sortOptions' => [
                self::SORT_DEFAULT => Craft::t('manytomany', 'Default'),
                self::SORT_TITLE => Craft::t('app', 'Title'),
                self::SORT_NEWEST => Craft::t('manytomany', 'Newest first'),
                self::SORT_OLDEST => Craft::t('manytomany', 'Oldest first'),
            ],
            'field' => $this,
            'sourceTypes' => $sourceTypes,
            'sourceTypeOptions' => $sourceTypeOptions,
            'entryTypes' => $entryTypeOptions,
            'fields' => $fields,
            'viewModes' => [
                BaseRelationField::VIEW_MODE_LIST => Craft::t('app', 'List'),
                BaseRelationField::VIEW_MODE_LIST_INLINE => Craft::t('app', 'Inline list'),
                BaseRelationField::VIEW_MODE_CARDS => Craft::t('app', 'Cards'),
                BaseRelationField::VIEW_MODE_CARDS_GRID => Craft::t('app', 'Card grid'),
            ],
        ]);
    }

    public function afterElementSave(ElementInterface $element, bool $isNew): void
    {
        $changes = $this->_preparedChanges[$element] ?? null;

        if ($changes !== null) {
            unset($this->_preparedChanges[$element]);
            ManyToMany::$plugin->getRelations()->saveRelationship($element, $changes, $this);
        }

        parent::afterElementSave($element, $isNew);
    }

    public function getPreviewHtml($value, ElementInterface $element): string
    {
        return Cp::elementPreviewHtml($this->_viewableElements($value));
    }

    public function getEagerLoadingMap(array $sourceElements): array|null|false
    {
        $sourceValue = $this->source['value'] ?? null;
        $adapter = $this->getSourceAdapter();

        if (!$sourceValue || !$this->singleField || empty($sourceElements) || !$adapter) {
            return false;
        }

        $fieldId = Craft::$app->getFields()->getFieldByUid($this->singleField)?->id;

        if (!$fieldId || !$adapter->sourceExists($sourceValue)) {
            return false;
        }

        $map = $adapter->getEagerLoadingMap($sourceElements, $sourceValue, $fieldId);

        if (is_array($map) && !empty($map['map']) && $this->sortBy !== self::SORT_DEFAULT) {
            // Reorder the mappings so eager-loaded values follow the same display order as lazy ones.
            $order = array_flip(array_map(
                fn(ElementInterface $element) => (string)$element->id,
                $this->_sortElements($map['elementType']::find()->id(array_column($map['map'], 'target'))->siteId($sourceElements[0]->siteId)->status(null)->all()),
            ));
            usort($map['map'], fn(array $a, array $b) => ($order[(string)$a['target']] ?? PHP_INT_MAX) <=> ($order[(string)$b['target']] ?? PHP_INT_MAX));
        }

        return $map;
    }

    public function getEagerLoadingGqlConditions(): ?array
    {
        $sourceValue = $this->source['value'] ?? null;
        $adapter = $this->getSourceAdapter();

        if (!$sourceValue || !$adapter || !$adapter->sourceExists($sourceValue)) {
            return null;
        }

        return $adapter->getEagerLoadingGqlConditions($sourceValue);
    }

    public function getContentGqlType(): array
    {
        $adapter = $this->getSourceAdapter() ?? ManyToMany::$plugin->getRelationSources()->getSourceByElementType(Entry::class);
        $interface = $adapter->gqlInterface();
        $arguments = $adapter->gqlArguments();
        $resolver = $adapter->gqlResolver();

        return [
            'name' => $this->handle,
            'type' => Type::nonNull(Type::listOf($interface::getType())),
            'args' => $arguments::getArguments(),
            'resolve' => function($source, $arguments, $context, $resolveInfo) use ($resolver) {
                $target = $source->{$this->handle};
                $target = $target instanceof ElementCollection ? $target->all() : (array)$target;

                // Authenticated schemas only return elements their user can view, as Craft's relation fields do.
                $schemaUser = method_exists(GqlHelper::class, 'getSchemaUser') ? GqlHelper::getSchemaUser() : null;

                if ($schemaUser) {
                    $elements = Craft::$app->getElements();
                    $target = array_values(array_filter($target, fn(ElementInterface $element) => $elements->canView($element, $schemaUser)));
                }

                if (empty($arguments)) {
                    return $target;
                }

                // Convert the already-resolved elements to a query when field arguments need to be applied.
                $arguments['id'] = ArrayHelper::getColumn($target, 'id');
                $arguments['siteId'] = $target[0]->siteId ?? null;

                return $resolver::resolve(null, $arguments, $context, $resolveInfo);
            },
            'complexity' => GqlHelper::relatedArgumentComplexity(GqlService::GRAPHQL_COMPLEXITY_EAGER_LOAD),
        ];
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['sourceElementType'], 'in', 'range' => array_keys(ManyToMany::$plugin->getRelationSources()->getAllSources())];
        $rules[] = [['source'], 'validateSource'];
        $rules[] = [['singleField'], 'validateAssociatedField'];
        $rules[] = [['entryTypes'], 'each', 'rule' => ['string']];
        $rules[] = [['entryTypes'], 'validateEntryTypes'];
        $rules[] = [['minRelations', 'maxRelations'], 'number', 'integerOnly' => true, 'min' => 1, 'skipOnEmpty' => true];
        $rules[] = [['minRelations'], 'compare', 'compareAttribute' => 'maxRelations', 'operator' => '<=', 'type' => 'number', 'when' => fn() => $this->maxRelations !== null];
        $rules[] = [['sortBy'], 'in', 'range' => [self::SORT_DEFAULT, self::SORT_TITLE, self::SORT_NEWEST, self::SORT_OLDEST]];
        $rules[] = [['viewMode'], 'in', 'range' => [
            BaseRelationField::VIEW_MODE_LIST,
            BaseRelationField::VIEW_MODE_LIST_INLINE,
            BaseRelationField::VIEW_MODE_CARDS,
            BaseRelationField::VIEW_MODE_CARDS_GRID,
        ]];

        return $rules;
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $view = Craft::$app->getView();

        // Validate settings
        if (empty($this->source)) {
            return Craft::t('manytomany', 'To use the Many to Many plugin you need to set a source.');
        }

        if (empty($this->singleField)) {
            return Craft::t('manytomany', 'To use the Many to Many plugin you need associate it with a related field.');
        }

        $singleFieldModel = Craft::$app->getFields()->getFieldByUid($this->singleField);

        if ($singleFieldModel && $singleFieldModel->getIsTranslatable(null)) {
            return Craft::t('manytomany', 'The Many to Many plugin does not currently work with localized content.');
        }

        $adapter = $this->getSourceAdapter();
        $sourceValue = $this->source['value'] ?? null;
        $targetElementType = $singleFieldModel instanceof BaseRelationField ? $singleFieldModel::elementType() : null;

        if (!$adapter || !$sourceValue || !$adapter->sourceExists($sourceValue)) {
            return Craft::t('manytomany', 'This relationship field does not have a valid linked source.');
        }

        if (!$singleFieldModel instanceof BaseRelationField || !$targetElementType || !$element instanceof $targetElementType) {
            return Craft::t('manytomany', 'The associated field cannot relate to this element type.');
        }

        // Match Craft relation fields: CP input includes disabled/non-live related entries.
        // Keep posted values as-is so validation failures don't lose the current selection.
        $relatedSection = $this->sourceElementType === Entry::class
            ? Craft::$app->getEntries()->getSectionByUid($sourceValue)
            : null;
        $criteria = $adapter->selectorCriteria($sourceValue);

        if ($relatedSection && !empty($this->entryTypes)) {
            $criteria['typeId'] = $this->getAllowedEntryTypeIds($relatedSection) ?: [0];
        }

        if (
            $this->singleField &&
            !self::isWorkingCopy($element) &&
            !$element->getIsRevision() &&
            !$element->isFieldDirty($this->handle)
        ) {
            $value = $this->_sortElements($adapter->findRelatedElements($element, $sourceValue, $singleFieldModel->id, true));
        }

        $value = $this->_viewableElements($value);
        $condition = $this->getSelectionCondition();

        if ($condition instanceof ElementCondition) {
            $condition->referenceElement = $element;
        }

        // An element can't relate to itself unless the field allows it.
        $disabledElementIds = !$this->allowSelfRelations && $element->id && $element instanceof $this->sourceElementType
            ? [$element->getCanonicalId()]
            : [];

        // Like Craft's relation fields, the inline search uses the selector source's own criteria.
        $searchCriteria = null;
        $selectorSources = $adapter->selectorSources($sourceValue);

        if ($this->showSearchInput && !$this->readOnly && is_array($selectorSources) && count($selectorSources) === 1) {
            $selectorSource = ElementHelper::findSource($adapter->elementType(), reset($selectorSources), 'field');
            $searchCriteria = array_merge($selectorSource['criteria'] ?? [], $criteria) ?: null;
        }

        return $view->renderTemplate('manytomany/field/input', [
            'name' => $this->handle,
            'value' => $value,
            'id' => Html::id($this->handle),
            'elementType' => $adapter->elementType(),
            'sources' => $adapter->selectorSources($sourceValue),
            'criteria' => empty($criteria) ? null : $criteria,
            'selectionLabel' => $this->selectionLabel ? Craft::t('site', $this->selectionLabel) : $adapter->defaultSelectionLabel(),
            'maxRelations' => $this->maxRelations,
            'viewMode' => $inline ? BaseRelationField::VIEW_MODE_LIST_INLINE : $this->viewMode,
            'readOnly' => $this->readOnly,
            'condition' => $condition,
            'referenceElement' => $element,
            'disabledElementIds' => $disabledElementIds,
            'searchCriteria' => $searchCriteria,
        ]);
    }


    // Private Methods
    // =========================================================================

    private function _addDraftAuthorizationError(ElementInterface $element): false
    {
        $element->addError($this->handle, Craft::t('manytomany', 'The draft relationship changes must be saved again by an authorized user.'));

        return false;
    }

    private function _authorizationForIds(ElementInterface $element, array $ids): ?string
    {
        $authorization = $this->_storedAuthorizations[$element] ?? null;

        if (!is_array($authorization) || $authorization['ids'] !== $ids) {
            return null;
        }

        return $authorization['token'];
    }

    private function _createDraftAuthorization(ElementInterface $draft, array $ids, int $actorId): string
    {
        $authorization = DraftAuthorization::create($this, $draft, $ids, $actorId);

        $this->_storedAuthorizations ??= new WeakMap();
        $this->_storedAuthorizations[$draft] = $authorization;

        return $authorization['token'];
    }

    /**
     * Whether a value on a canonical element was set in code (with `setFieldValue()`), rather than loaded from
     * the database, eager-loaded or posted from the control panel. Only those values are written to the sources.
     */
    private function _acceptsProgrammaticValue(ElementInterface $element, array $value): bool
    {
        if (
            self::isWorkingCopy($element) ||
            $element->getIsRevision() ||
            $element->propagating ||
            $element->resaving ||
            $element->duplicateOf !== null ||
            !$element->isFieldDirty($this->handle) ||
            $element->isFieldDirty(self::DIRTY_PROBE_HANDLE)
        ) {
            return false;
        }

        // Posted values and signed draft selections have their own normalization.
        return !array_key_exists('add', $value) && !array_key_exists('delete', $value) && !array_key_exists('ids', $value);
    }

    private function _normalizeProgrammaticValue(array $value, ElementInterface $element): array
    {
        $valid = true;
        $ids = $this->normalizeSourceIds(array_map(
            fn(mixed $item) => $item instanceof ElementInterface ? $item->id : $item,
            $value,
        ), $valid);

        $sourceValue = $this->source['value'] ?? null;
        $adapter = $this->getSourceAdapter();
        $elements = $adapter && $sourceValue && $adapter->sourceExists($sourceValue)
            ? $adapter->findElements($ids, $element, $sourceValue)
            : [];

        $this->_programmaticSelections ??= new WeakMap();
        $this->_programmaticSelections[$element] = [
            'ids' => $ids,
            'valid' => $valid && count($elements) === count($ids),
        ];

        return $elements;
    }

    private function _isUpdatingFromWorkingCopy(ElementInterface $element): bool
    {
        $workingCopy = $element->duplicateOf;

        return $workingCopy !== null &&
            self::isWorkingCopy($workingCopy) &&
            $element->updatingFromDerivative &&
            $element->id !== null &&
            $workingCopy->getCanonicalId() === $element->id;
    }

    /**
     * Whether an element is the one Craft makes from a nested element that was added to a draft, now that the draft is
     * being applied. Duplicating someone's draft into a new element doesn't count, so it can't apply their selection.
     */
    private function _isAppliedFromDraft(ElementInterface $element): bool
    {
        if (!$element->duplicateOf || !self::isNewInDraft($element->duplicateOf) || !$this->_isCopiedWithOwner($element)) {
            return false;
        }

        $owner = $element->getPrimaryOwner();

        return $this->_isUpdatingFromWorkingCopy($owner) || $this->_isAppliedFromDraft($owner);
    }

    /**
     * Whether a nested element is being copied because its owner is.
     */
    private function _isCopiedWithOwner(ElementInterface $element): bool
    {
        if (!$element instanceof NestedElementInterface || !$element->duplicateOf instanceof NestedElementInterface) {
            return false;
        }

        $copiedOwnerId = $element->getPrimaryOwner()?->duplicateOf?->id;

        return $copiedOwnerId !== null && $copiedOwnerId === $element->duplicateOf->getPrimaryOwnerId();
    }

    private function _selectionIsValid(ElementInterface $element, array $selection): bool
    {
        if (!$selection['valid']) {
            $element->addError($this->handle, Craft::t('manytomany', 'One or more selected elements are invalid.'));

            return false;
        }

        // An empty selection is left to the field's Required setting.
        if ($this->minRelations !== null && $selection['ids'] && count($selection['ids']) < $this->minRelations) {
            $element->addError($this->handle, Craft::t('manytomany', 'Select at least {limit, number} {limit, plural, one{element} other{elements}}.', [
                'limit' => $this->minRelations,
            ]));

            return false;
        }

        if (!$this->allowSelfRelations && $element->id && in_array($element->getCanonicalId(), $selection['ids'], true)) {
            $element->addError($this->handle, Craft::t('manytomany', 'An element can’t be related to itself.'));

            return false;
        }

        if ($this->maxRelations !== null && count($selection['ids']) > $this->maxRelations) {
            $element->addError($this->handle, Craft::t('manytomany', 'Select no more than {limit, number} {limit, plural, one{element} other{elements}}.', [
                'limit' => $this->maxRelations,
            ]));

            return false;
        }

        return true;
    }

    private function _sortElements(array $elements): array
    {
        if ($this->sortBy === self::SORT_DEFAULT || count($elements) < 2) {
            return $elements;
        }

        usort($elements, function(ElementInterface $a, ElementInterface $b) {
            return match ($this->sortBy) {
                self::SORT_TITLE => strnatcasecmp((string)$a->title, (string)$b->title),
                self::SORT_NEWEST => ($b->dateCreated?->getTimestamp() ?? 0) <=> ($a->dateCreated?->getTimestamp() ?? 0),
                self::SORT_OLDEST => ($a->dateCreated?->getTimestamp() ?? 0) <=> ($b->dateCreated?->getTimestamp() ?? 0),
                default => 0,
            } ?: $a->id <=> $b->id;
        });

        return $elements;
    }

    private function _viewableElements(mixed $value): array
    {
        if ($value instanceof ElementCollection) {
            $value = $value->all();
        }

        if (!is_array($value)) {
            return [];
        }

        $user = Craft::$app->getUser()->getIdentity();

        if (!$user) {
            return [];
        }

        $elements = Craft::$app->getElements();

        return array_values(array_filter(
            $value,
            fn(mixed $element) => $element instanceof ElementInterface && $elements->canView($element, $user),
        ));
    }

    private function _hiddenExistingElements(ElementInterface $element, RelationSourceInterface $adapter, string $sourceValue): array
    {
        if (self::isWorkingCopy($element) || $element->getIsRevision()) {
            $value = $element->getFieldValue($this->handle);
            $value = $value instanceof ElementCollection ? $value->all() : $value;
            $existingElements = is_array($value) ? $value : [];
        } else {
            $fieldId = $this->singleField ? Craft::$app->getFields()->getFieldByUid($this->singleField)?->id : null;
            $existingElements = $fieldId
                ? $adapter->findRelatedElements($element, $sourceValue, $fieldId, true)
                : [];
        }

        $viewableIds = array_flip(array_map(
            fn(ElementInterface $existingElement) => $existingElement->id,
            $this->_viewableElements($existingElements),
        ));

        return array_values(array_filter(
            $existingElements,
            fn(mixed $existingElement) => $existingElement instanceof ElementInterface && !isset($viewableIds[$existingElement->id]),
        ));
    }

    /**
     * Positive integer IDs from a submitted or programmatic value, without duplicates. `$valid` is false when any
     * value wasn't a positive integer.
     */
    public function normalizeSourceIds(mixed $values, ?bool &$valid = null): array
    {
        $valid = true;
        $sourceIds = [];

        if ($values === null || $values === '') {
            return [];
        }

        if (!is_array($values)) {
            $values = [$values];
        }

        foreach ($values as $value) {
            $sourceId = filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            if ($sourceId === false) {
                $valid = false;

                continue;
            }

            $sourceIds[] = $sourceId;
        }

        return array_values(array_unique($sourceIds));
    }

    /**
     * Condition for elements that have at least one inverse relation via the associated field.
     */
    private static function existsQueryCondition(self $field): ?array
    {
        $sourceValue = $field->source['value'] ?? null;
        $adapter = $field->getSourceAdapter();

        if (!$field->singleField || !$sourceValue || !$adapter || !$adapter->sourceExists($sourceValue)) {
            return null;
        }

        $associatedFieldId = Craft::$app->getFields()->getFieldByUid($field->singleField)?->id;

        if (!$associatedFieldId) {
            return null;
        }

        return $adapter->existsQueryCondition(
            $associatedFieldId,
            $sourceValue,
            sprintf('%s_%s', $field->handle, StringHelper::randomString(5)),
        );
    }

}
