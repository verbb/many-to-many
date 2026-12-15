<?php
namespace verbb\manytomany\services;

// Deprecated in 4.1.0. Use `verbb\manytomany\services\Relations` through `ManyToMany::$plugin->getRelations()`.
class_alias(Relations::class, 'verbb\manytomany\services\Service');
