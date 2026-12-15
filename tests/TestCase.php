<?php

declare(strict_types=1);

namespace Tests;

use Craft;
use PHPUnit\Framework\TestCase as BaseTestCase;
use RuntimeException;
use Tests\Support\Fixtures;
use verbb\manytomany\ManyToMany;
use verbb\manytomany\services\RelationSources;
use verbb\manytomany\services\Relations;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(Craft::class) || !Craft::$app?->getIsInstalled()) {
            throw new RuntimeException('Craft application must be bootstrapped before running integration tests.');
        }

        Fixtures::ensure();

        // Each test models a separate request. The plugin service keeps draft-application state per request.
        ManyToMany::$plugin->set('relations', Relations::class);
        ManyToMany::$plugin->set('relationSources', RelationSources::class);
        Craft::$app->getUser()->setIdentity(Fixtures::admin());
        Craft::$app->getSites()->setCurrentSite(Craft::$app->getSites()->getPrimarySite());
    }

    protected function tearDown(): void
    {
        Craft::$app->getUser()->setIdentity(null);

        parent::tearDown();
    }
}
