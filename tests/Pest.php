<?php
// Plugin-specific Pest hooks and datasets belong here.

use craft\events\RegisterComponentTypesEvent;
use Tests\Support\TagSource;
use verbb\manytomany\services\RelationSources;
use yii\base\Event;

require_once __DIR__ . '/Support/functions.php';

// A third-party style relation source, registered the way another plugin would.
Event::on(RelationSources::class, RelationSources::EVENT_REGISTER_RELATION_SOURCE_TYPES, function(RegisterComponentTypesEvent $event) {
    $event->types[] = TagSource::class;
});

uses(Tests\TestCase::class)->in('Fields', 'Performance', 'Providers', 'Queries', 'Relationships', 'Services');
