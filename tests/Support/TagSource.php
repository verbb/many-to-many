<?php

declare(strict_types=1);

namespace Tests\Support;

use Craft;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Tag;
use craft\elements\db\ElementQueryInterface;
use craft\gql\arguments\elements\Tag as TagArguments;
use craft\gql\interfaces\elements\Tag as TagInterface;
use craft\gql\resolvers\elements\Tag as TagResolver;
use verbb\manytomany\base\RelationSource;

/**
 * A relation source registered only through the public event, standing in for a third-party element type.
 * Many to Many has no built-in support for tags, so this proves the contract needs no core changes.
 */
class TagSource extends RelationSource
{
    public function elementType(): string
    {
        return Tag::class;
    }

    public function label(): string
    {
        return 'Tags';
    }

    public function sourceType(): string
    {
        return 'tagGroup';
    }

    public function sourceLabel(): string
    {
        return 'Linked Tag Group';
    }

    public function sourceInstructions(): string
    {
        return 'Choose the tag group containing the tags that own the associated field.';
    }

    public function sourceOptions(): array
    {
        $options = [];

        foreach (Craft::$app->getTags()->getAllTagGroups() as $group) {
            $options[$group->uid] = $group->name;
        }

        return $options;
    }

    public function sourceExists(string $sourceValue): bool
    {
        return Craft::$app->getTags()->getTagGroupByUid($sourceValue) !== null;
    }

    public function defaultSelectionLabel(): string
    {
        return 'Add a tag';
    }

    public function selectorSources(string $sourceValue): array
    {
        return ["taggroup:$sourceValue"];
    }

    public function getEagerLoadingGqlConditions(string $sourceValue): ?array
    {
        if (!in_array($sourceValue, \craft\helpers\Gql::extractAllowedEntitiesFromSchema()['taggroups'] ?? [], true)) {
            return null;
        }

        return ['groupId' => [$this->_groupId($sourceValue)]];
    }

    public function gqlInterface(): string
    {
        return TagInterface::class;
    }

    public function gqlArguments(): string
    {
        return TagArguments::class;
    }

    public function gqlResolver(): string
    {
        return TagResolver::class;
    }

    public function applySource(ElementQueryInterface $query, string $sourceValue): void
    {
        $query->groupId($this->_groupId($sourceValue));
    }

    protected function _sourceCriteria(string $sourceValue): array
    {
        return ['groupId' => $this->_groupId($sourceValue)];
    }

    protected function _applyExistsSource(Query $query, string $sourceValue, string $namespace): void
    {
        $query
            ->innerJoin(["tags_$namespace" => Table::TAGS], "[[tags_$namespace.id]] = [[elements_$namespace.id]]")
            ->andWhere(["tags_$namespace.groupId" => $this->_groupId($sourceValue)]);
    }

    private function _groupId(string $sourceValue): int
    {
        return Craft::$app->getTags()->getTagGroupByUid($sourceValue)?->id ?? 0;
    }
}
