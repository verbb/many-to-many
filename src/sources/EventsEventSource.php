<?php
namespace verbb\manytomany\sources;

use verbb\manytomany\base\RelationSource;

use Craft;
use craft\db\Query;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Gql;

use verbb\events\Events;
use verbb\events\elements\Event;
use verbb\events\gql\arguments\EventArguments;
use verbb\events\gql\interfaces\EventInterface;
use verbb\events\gql\resolvers\EventResolver;

/**
 * Verbb Events events as the elements that own the associated field. Only registered when Events is enabled.
 */
class EventsEventSource extends RelationSource
{
    // Public Methods
    // =========================================================================

    public function elementType(): string
    {
        return Event::class;
    }

    public function label(): string
    {
        return Craft::t('events', 'Events');
    }

    public function sourceType(): string
    {
        return 'eventType';
    }

    public function sourceLabel(): string
    {
        return Craft::t('manytomany', 'Linked Event Type');
    }

    public function sourceInstructions(): string
    {
        return Craft::t('manytomany', 'Choose the event type containing the events that own the associated field.');
    }

    public function sourceOptions(): array
    {
        $options = [];

        foreach (Events::$plugin->getEventTypes()->getAllEventTypes() as $eventType) {
            $options[$eventType->uid] = $eventType->name;
        }

        return $options;
    }

    public function sourceExists(string $sourceValue): bool
    {
        return Events::$plugin->getEventTypes()->getEventTypeByUid($sourceValue) !== null;
    }

    public function defaultSelectionLabel(): string
    {
        return Craft::t('manytomany', 'Add an event');
    }

    public function selectorSources(string $sourceValue): array
    {
        return ["eventType:$sourceValue"];
    }

    public function getEagerLoadingGqlConditions(string $sourceValue): ?array
    {
        if (!in_array($sourceValue, Gql::extractAllowedEntitiesFromSchema()['eventsEventTypes'] ?? [], true)) {
            return null;
        }

        $eventTypeId = $this->_eventTypeId($sourceValue);

        return $eventTypeId ? ['typeId' => [$eventTypeId]] : null;
    }

    public function gqlInterface(): string
    {
        return EventInterface::class;
    }

    public function gqlArguments(): string
    {
        return EventArguments::class;
    }

    public function gqlResolver(): string
    {
        return EventResolver::class;
    }

    public function applySource(ElementQueryInterface $query, string $sourceValue): void
    {
        $query->typeId($this->_eventTypeId($sourceValue) ?? 0);
    }


    // Protected Methods
    // =========================================================================

    protected function _sourceCriteria(string $sourceValue): array
    {
        return ['typeId' => $this->_eventTypeId($sourceValue) ?? 0];
    }

    protected function _applyExistsSource(Query $query, string $sourceValue, string $namespace): void
    {
        $elementsAlias = "elements_$namespace";
        $eventsAlias = "events_$namespace";
        $currentTimeDb = $this->_currentTimeDb();

        // Events are live between their post and expiry dates, like entries.
        $query
            ->innerJoin([$eventsAlias => '{{%events_events}}'], "[[$eventsAlias.id]] = [[$elementsAlias.id]]")
            ->andWhere(["$eventsAlias.typeId" => $this->_eventTypeId($sourceValue) ?? 0])
            ->andWhere(['<=', "$eventsAlias.postDate", $currentTimeDb])
            ->andWhere([
                'or',
                ["$eventsAlias.expiryDate" => null],
                ['>', "$eventsAlias.expiryDate", $currentTimeDb],
            ]);
    }


    // Private Methods
    // =========================================================================

    private function _eventTypeId(string $sourceValue): ?int
    {
        return Events::$plugin->getEventTypes()->getEventTypeByUid($sourceValue)?->id;
    }
}
