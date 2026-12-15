<?php
namespace verbb\manytomany\services;

use verbb\manytomany\base\RelationSourceInterface;
use verbb\manytomany\sources\AssetSource;
use verbb\manytomany\sources\CategorySource;
use verbb\manytomany\sources\CommerceProductSource;
use verbb\manytomany\sources\EntrySource;
use verbb\manytomany\sources\EventsEventSource;
use verbb\manytomany\sources\UserSource;

use Craft;
use craft\base\Component;
use craft\events\RegisterComponentTypesEvent;

use yii\base\InvalidConfigException;

class RelationSources extends Component
{
    // Constants
    // =========================================================================

    /**
     * Register relation source classes for other element types. Each class must implement
     * `RelationSourceInterface`, and only one source can handle each element type.
     */
    public const EVENT_REGISTER_RELATION_SOURCE_TYPES = 'registerRelationSourceTypes';


    // Properties
    // =========================================================================

    private ?array $_sources = null;


    // Public Methods
    // =========================================================================

    /**
     * Returns every registered relation source, indexed by the element type it handles.
     */
    public function getAllSources(): array
    {
        if ($this->_sources !== null) {
            return $this->_sources;
        }

        $types = [
            EntrySource::class,
            CategorySource::class,
            UserSource::class,
            AssetSource::class,
        ];

        // Optional integrations reference their plugin's classes, so only register them when it's enabled.
        $plugins = Craft::$app->getPlugins();

        if ($plugins->isPluginEnabled('commerce')) {
            $types[] = CommerceProductSource::class;
        }

        if ($plugins->isPluginEnabled('events')) {
            $types[] = EventsEventSource::class;
        }

        $event = new RegisterComponentTypesEvent([
            'types' => $types,
        ]);

        $this->trigger(self::EVENT_REGISTER_RELATION_SOURCE_TYPES, $event);

        $sources = [];

        foreach ($event->types as $type) {
            $source = Craft::createObject($type);

            if (!$source instanceof RelationSourceInterface) {
                throw new InvalidConfigException(sprintf('%s must implement %s.', $type, RelationSourceInterface::class));
            }

            $elementType = $source->elementType();

            // Two sources for one element type would make field settings ambiguous, so fail loudly.
            if (isset($sources[$elementType])) {
                throw new InvalidConfigException(sprintf('Both %s and %s register a relation source for %s.', $sources[$elementType]::class, $type, $elementType));
            }

            $sources[$elementType] = $source;
        }

        return $this->_sources = $sources;
    }

    public function getSourceByElementType(string $elementType): ?RelationSourceInterface
    {
        return $this->getAllSources()[$elementType] ?? null;
    }
}
