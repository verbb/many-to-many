<?php
namespace verbb\manytomany\sources;

use verbb\manytomany\ManyToMany;
use verbb\manytomany\base\RelationSourceInterface;

use Craft;

/**
 * @deprecated in 4.1.0. Use `ManyToMany::$plugin->getRelationSources()` instead.
 */
class RelationSources
{
    // Static Methods
    // =========================================================================

    public static function all(): array
    {
        Craft::$app->getDeprecator()->log(__METHOD__, '`RelationSources::all()` has been deprecated. Use `ManyToMany::$plugin->getRelationSources()->getAllSources()` instead.');

        return ManyToMany::$plugin->getRelationSources()->getAllSources();
    }

    public static function get(string $elementType): ?RelationSourceInterface
    {
        Craft::$app->getDeprecator()->log(__METHOD__, '`RelationSources::get()` has been deprecated. Use `ManyToMany::$plugin->getRelationSources()->getSourceByElementType()` instead.');

        return ManyToMany::$plugin->getRelationSources()->getSourceByElementType($elementType);
    }
}
