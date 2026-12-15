<?php
namespace verbb\manytomany\base;

use verbb\manytomany\ManyToMany;
use verbb\manytomany\services\RelationSources;
use verbb\manytomany\services\Relations;

use verbb\base\LogTrait;
use verbb\base\helpers\Plugin;

trait PluginTrait
{
    // Properties
    // =========================================================================

    public static ?ManyToMany $plugin = null;


    // Traits
    // =========================================================================

    use LogTrait;


    // Static Methods
    // =========================================================================

    public static function config(): array
    {
        Plugin::bootstrapPlugin('manytomany');

        return [
            'components' => [
                'relations' => Relations::class,
                'relationSources' => RelationSources::class,
                // Deprecated in 4.1.0. Resolves to the relations service so both names share one instance.
                'service' => static fn() => ManyToMany::$plugin->getRelations(),
            ],
        ];
    }


    // Public Methods
    // =========================================================================

    public function getRelations(): Relations
    {
        return $this->get('relations');
    }

    public function getRelationSources(): RelationSources
    {
        return $this->get('relationSources');
    }

    /**
     * @deprecated in 4.1.0. Use `getRelations()` instead.
     */
    public function getService(): Relations
    {
        return $this->getRelations();
    }

}
