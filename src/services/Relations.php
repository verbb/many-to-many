<?php
namespace verbb\manytomany\services;

use verbb\manytomany\events\RelationshipEvent;
use verbb\manytomany\fields\ManyToManyField;

use Craft;
use craft\base\Component;
use craft\base\ElementInterface;
use craft\elements\ElementCollection;
use craft\elements\Entry;
use craft\elements\User;
use craft\elements\conditions\ElementCondition;
use craft\elements\db\ElementQueryInterface;
use craft\errors\InvalidElementException;
use craft\fieldlayoutelements\CustomField;
use craft\fields\BaseRelationField;

use Throwable;

class Relations extends Component
{
    // Constants
    // =========================================================================

    /**
     * Fired once a relationship change has been validated, before any source element is saved. Set `isValid` to
     * false to reject the change. Adding an error to the event's element explains why to the author.
     */
    public const EVENT_BEFORE_SAVE_RELATIONSHIP = 'beforeSaveRelationship';

    /**
     * Fired after every changed source element has been saved.
     */
    public const EVENT_AFTER_SAVE_RELATIONSHIP = 'afterSaveRelationship';


    // Properties
    // =========================================================================

    private array $_draftApplications = [];


    // Public Methods
    // =========================================================================

    /**
     * Relates a canonical target element to exactly the given source element IDs, through a Many to Many field,
     * without saving the target element itself.
     *
     * Permissions are checked against `$user`, or the current user when it's omitted. Console requests without a
     * user are trusted and skip permission checks. Errors are added to the target element, and the method returns
     * false when nothing could be changed.
     */
    public function setRelatedElements(ElementInterface $target, ManyToManyField|string $field, array $sourceIds, ?User $user = null): bool
    {
        $fieldType = is_string($field) ? $target->getFieldLayout()?->getFieldByHandle($field) : $field;

        if (!$fieldType instanceof ManyToManyField) {
            $target->addError(is_string($field) ? $field : $field->handle, Craft::t('manytomany', 'This relationship field is not configured correctly.'));

            return false;
        }

        if (!$target->id || ManyToManyField::isWorkingCopy($target) || $target->getIsRevision()) {
            $target->addError($fieldType->handle, Craft::t('manytomany', 'Relationships can only be set on saved, canonical elements.'));

            return false;
        }

        $valid = true;
        $ids = $fieldType->normalizeSourceIds($sourceIds, $valid);

        if (!$valid) {
            $target->addError($fieldType->handle, Craft::t('manytomany', 'One or more selected elements are invalid.'));

            return false;
        }

        $changes = $this->prepareRelationshipChanges($fieldType, $target, $ids, $user, $this->isTrustedContext($user));

        if ($changes === null) {
            return false;
        }

        $transaction = Craft::$app->getDb()->beginTransaction();

        try {
            $this->saveRelationship($target, $changes, $fieldType);
            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();

            throw $e;
        }

        return true;
    }

    /**
     * Console requests without a signed-in user run trusted code, such as migrations, scripts and queue jobs.
     * Web requests never get this, so an anonymous request can't change relations it couldn't edit.
     */
    public function isTrustedContext(?User $user = null): bool
    {
        return $user === null &&
            Craft::$app->getRequest()->getIsConsoleRequest() &&
            Craft::$app->getUser()->getIdentity() === null;
    }

    public function prepareRelationshipChanges(ManyToManyField $fieldType, ElementInterface $element, array $desiredIds, ?User $user = null, bool $trusted = false): ?array
    {
        if ($element->getIsRevision()) {
            return [];
        }

        $sourceValue = $fieldType->source['value'] ?? null;
        $adapter = $fieldType->getSourceAdapter();
        $associatedField = $fieldType->singleField ? Craft::$app->getFields()->getFieldByUid($fieldType->singleField) : null;
        $targetElementType = $associatedField instanceof BaseRelationField ? $associatedField::elementType() : null;

        if (
            !$sourceValue ||
            !$adapter ||
            !$adapter->sourceExists($sourceValue) ||
            !$associatedField instanceof BaseRelationField ||
            !$targetElementType ||
            !$element instanceof $targetElementType ||
            $associatedField->getIsTranslatable(null)
        ) {
            $element->addError($fieldType->handle, Craft::t('manytomany', 'This relationship field is not configured correctly.'));

            return null;
        }

        $relationshipOwner = ManyToManyField::isWorkingCopy($element) ? $element->getCanonical() : $element;
        $desiredElements = $this->_indexElements($adapter->findElements($desiredIds, $element, $sourceValue));

        if (count($desiredElements) !== count($desiredIds)) {
            $element->addError($fieldType->handle, Craft::t('manytomany', 'One or more selected elements are invalid.'));

            return null;
        }

        // Relations saved for a nested element that was added to a draft don't carry over to the one made from it
        $currentElements = ManyToManyField::isNewInDraft($element) ? [] : $this->_indexElements($adapter->findRelatedElements(
            $relationshipOwner,
            $sourceValue,
            $associatedField->id,
            true,
        ));

        if ($fieldType->sourceElementType === Entry::class && !empty($fieldType->entryTypes)) {
            $section = Craft::$app->getEntries()->getSectionByUid($sourceValue);
            $allowedEntryTypeIds = array_flip($fieldType->getAllowedEntryTypeIds($section));

            foreach ($desiredElements as $sourceId => $desiredElement) {
                if (!isset($currentElements[$sourceId]) && !isset($allowedEntryTypeIds[$desiredElement->typeId])) {
                    $element->addError($fieldType->handle, Craft::t('manytomany', 'One or more selected entry types are not allowed.'));

                    return null;
                }
            }
        }

        $toAdd = array_diff_key($desiredElements, $currentElements);
        $toDelete = array_diff_key($currentElements, $desiredElements);

        // The selection condition filters the element selector, but it's also checked here so a crafted request
        // or a value set in code can't add an element the condition excludes.
        $condition = $fieldType->getSelectionCondition();

        if ($condition && $toAdd) {
            if ($condition instanceof ElementCondition) {
                $condition->referenceElement = $element;
            }

            foreach ($toAdd as $sourceElement) {
                if (!$condition->matchElement($sourceElement)) {
                    $element->addError($fieldType->handle, Craft::t('manytomany', 'One or more selected elements are not allowed.'));

                    return null;
                }
            }
        }

        if (empty($toAdd) && empty($toDelete)) {
            return [];
        }

        $user ??= Craft::$app->getUser()->getIdentity();
        $elements = Craft::$app->getElements();

        if (!$trusted && !$user) {
            $element->addError($fieldType->handle, Craft::t('manytomany', 'You are not authorized to update the selected elements.'));

            return null;
        }

        // Relations hidden from this editor were not present in the field submission and must remain unchanged.
        if (!$trusted) {
            $toDelete = array_filter(
                $toDelete,
                fn(ElementInterface $sourceElement) => $elements->canView($sourceElement, $user),
            );
        }

        $modifiedElements = $toAdd + $toDelete;

        if (empty($modifiedElements)) {
            return [];
        }

        $changes = [];

        foreach ($modifiedElements as $sourceId => $sourceElement) {
            $layoutElements = $this->_associatedLayoutElements($sourceElement, $associatedField->uid);
            $field = $layoutElements ? reset($layoutElements)->getField() : null;
            $isAdd = isset($toAdd[$sourceId]);

            if (!$field instanceof BaseRelationField || $field::elementType() !== $targetElementType || $field->getIsTranslatable($sourceElement)) {
                $element->addError($fieldType->handle, Craft::t('manytomany', 'One or more selected elements cannot store this relationship.'));

                return null;
            }

            if (!$trusted) {
                // Honour the associated field's user-based conditions, so a field Craft hides from or locks for this
                // person can't be changed from the other side. Element-based conditions describe the layout, not
                // who may edit, so they aren't applied here.
                $layoutElement = $this->_firstEditableLayoutElement($layoutElements, $user);

                if (!$layoutElement || !$elements->canView($sourceElement, $user) || !$elements->canSave($sourceElement, $user)) {
                    $element->addError($fieldType->handle, Craft::t('manytomany', 'You are not authorized to update the selected elements.'));

                    return null;
                }

                // Write through the layout element that was checked, for layouts that include the field more than once.
                $field = $layoutElement->getField();
            }

            // Check the source field's own limit up front, rather than letting the source save fail later. Relation
            // settings live on the global field, while the layout's copy can lag behind in long-running processes.
            if ($isAdd && $associatedField->maxRelations && count($this->_currentRelationIds($sourceElement, $field)) >= $associatedField->maxRelations) {
                $element->addError($fieldType->handle, Craft::t('manytomany', 'One or more selected elements already have the maximum number of relations.'));

                return null;
            }

            $changes[] = [
                'source' => $sourceElement,
                'field' => $field,
                'add' => $isAdd,
            ];
        }

        if ($this->hasEventHandlers(self::EVENT_BEFORE_SAVE_RELATIONSHIP)) {
            $event = $this->_createRelationshipEvent($fieldType, $element, $changes);
            $this->trigger(self::EVENT_BEFORE_SAVE_RELATIONSHIP, $event);

            if (!$event->isValid) {
                if (!$element->hasErrors($fieldType->handle)) {
                    $element->addError($fieldType->handle, Craft::t('manytomany', 'The relationship change was not allowed.'));
                }

                return null;
            }
        }

        return $changes;
    }

    public function registerDraftApplication(ManyToManyField $fieldType, ElementInterface $draft, array $changes): void
    {
        $this->_draftApplications[$this->_draftApplicationKey($fieldType, $draft)] = $changes;
    }

    public function getDraftApplicationChanges(ManyToManyField $fieldType, ElementInterface $element): ?array
    {
        $key = $this->_draftApplicationKey($fieldType, $element);

        return $this->_draftApplications[$key] ?? null;
    }

    public function saveRelationship(ElementInterface $element, array $changes, ?ManyToManyField $fieldType = null): void
    {
        if (ManyToManyField::isWorkingCopy($element) || $element->getIsRevision() || empty($changes)) {
            return;
        }

        $targetId = $element->getCanonicalId();

        foreach ($changes as $change) {
            $sourceElement = $change['source'];
            $field = $change['field'];
            $currentRelations = $this->_currentRelationIds($sourceElement, $field);

            if ($change['add']) {
                if (!in_array($targetId, $currentRelations, true)) {
                    // Place the new relation where the source field would, leaving every other relation in order.
                    $placement = Craft::$app->getFields()->getFieldByUid($field->uid)?->defaultPlacement ?? $field->defaultPlacement;

                    if ($placement === BaseRelationField::DEFAULT_PLACEMENT_BEGINNING) {
                        array_unshift($currentRelations, $targetId);
                    } else {
                        $currentRelations[] = $targetId;
                    }
                }
            } else {
                $currentRelations = array_values(array_filter(
                    $currentRelations,
                    fn(int $relationId) => $relationId !== $targetId,
                ));
            }

            $sourceElement->setFieldValue($field->handle, $currentRelations);

            if (!Craft::$app->getElements()->saveElement($sourceElement)) {
                if (!$fieldType) {
                    throw new InvalidElementException($sourceElement, Craft::t('manytomany', 'A related element could not be saved.'));
                }

                // Craft redisplays the element attached to this exception, so attach the one being edited and explain
                // which related element failed. The surrounding save transaction rolls everything back.
                $sourceErrors = array_values($sourceElement->getFirstErrors());
                $element->addError($fieldType->handle, Craft::t('manytomany', '“{title}” couldn’t be saved: {error}', [
                    'title' => (string)$sourceElement,
                    'error' => $sourceErrors[0] ?? Craft::t('manytomany', 'Unknown error.'),
                ]));

                throw new InvalidElementException($element, Craft::t('manytomany', 'A related element could not be saved.'));
            }
        }

        Craft::$app->getElements()->invalidateCachesForElement($element);

        if ($fieldType && $this->hasEventHandlers(self::EVENT_AFTER_SAVE_RELATIONSHIP)) {
            $this->trigger(self::EVENT_AFTER_SAVE_RELATIONSHIP, $this->_createRelationshipEvent($fieldType, $element, $changes));
        }
    }


    // Private Methods
    // =========================================================================

    private function _createRelationshipEvent(ManyToManyField $fieldType, ElementInterface $element, array $changes): RelationshipEvent
    {
        $added = [];
        $removed = [];

        foreach ($changes as $change) {
            if ($change['add']) {
                $added[] = $change['source'];
            } else {
                $removed[] = $change['source'];
            }
        }

        return new RelationshipEvent([
            'element' => $element,
            'field' => $fieldType,
            'addedElements' => $added,
            'removedElements' => $removed,
        ]);
    }

    /**
     * IDs stored on a source element's relation field, in order and including disabled or scheduled elements.
     */
    private function _currentRelationIds(ElementInterface $sourceElement, BaseRelationField $field): array
    {
        $value = $sourceElement->getFieldValue($field->handle);

        if ($value instanceof ElementQueryInterface) {
            return array_map('intval', (clone $value)
                ->status(null)
                ->siteId('*')
                ->unique()
                ->limit(null)
                ->ids());
        }

        if ($value instanceof ElementCollection) {
            return array_map('intval', $value->ids()->all());
        }

        return [];
    }

    /**
     * The layout elements on a source element's field layout that hold the associated field.
     */
    private function _associatedLayoutElements(ElementInterface $sourceElement, string $fieldUid): array
    {
        $layoutElements = [];

        foreach ($sourceElement->getFieldLayout()?->getCustomFieldElements() ?? [] as $layoutElement) {
            if ($layoutElement->getFieldUid() === $fieldUid) {
                $layoutElements[] = $layoutElement;
            }
        }

        return $layoutElements;
    }

    /**
     * The first layout element whose user-based visibility and edit conditions allow this user, if any.
     *
     * Craft's own `showInForm()` and `editable()` read the signed-in user, but a draft is applied as its author, so
     * the conditions are matched against the given user directly.
     */
    private function _firstEditableLayoutElement(array $layoutElements, User $user): ?CustomField
    {
        foreach ($layoutElements as $layoutElement) {
            if ($layoutElement->getUserCondition()?->matchElement($user) === false) {
                continue;
            }

            if ($layoutElement->getEditCondition()?->matchElement($user) === false) {
                continue;
            }

            return $layoutElement;
        }

        return null;
    }

    private function _indexElements(array $elements): array
    {
        $indexed = [];

        foreach ($elements as $element) {
            $indexed[$element->id] = $element;
        }

        return $indexed;
    }

    private function _draftApplicationKey(ManyToManyField $fieldType, ElementInterface $element): string
    {
        $draft = $element->duplicateOf && ManyToManyField::isWorkingCopy($element->duplicateOf) ? $element->duplicateOf : $element;

        return implode(':', [
            $draft->uid ?? $draft->id ?? '',
            $fieldType->getAuthorizationIdentity(),
        ]);
    }
}
