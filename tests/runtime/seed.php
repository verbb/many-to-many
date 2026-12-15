<?php
// Installs the optional plugins Many to Many integrates with, so their relation sources can be tested.
// Each runs as a normal Craft plugin install in its own process, after Many to Many is installed.
require __DIR__ . '/bootstrap.php';

$craft = CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

foreach (['commerce', 'events'] as $handle) {
    $command = [PHP_BINARY, __DIR__ . '/craft.php', 'plugin/install', $handle, '--interactive=0'];
    passthru(implode(' ', array_map('escapeshellarg', $command)), $code);

    if ($code !== 0) {
        throw new RuntimeException("Could not install $handle for the test suite.");
    }
}
