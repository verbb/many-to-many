<?php
namespace verbb\manytomany\events;

use verbb\manytomany\fields\ManyToManyField;

use craft\base\ElementInterface;
use craft\events\CancelableEvent;

class RelationshipEvent extends CancelableEvent
{
    // Properties
    // =========================================================================

    /**
     * The element the Many to Many field belongs to.
     */
    public ?ElementInterface $element = null;

    public ?ManyToManyField $field = null;

    /**
     * Source elements gaining a relation to the element.
     */
    public array $addedElements = [];

    /**
     * Source elements losing their relation to the element.
     */
    public array $removedElements = [];
}
