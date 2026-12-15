# Installation & Setup

You can install Many to Many via the plugin store, or through Composer.

## Craft Plugin Store

To install **Many to Many**, navigate to the _Plugin Store_ section of your Craft control panel, search for `Many to Many`, and click the _Install_ button.

## Composer

You can also add the package to your project using Composer and the command line.

1. Open your terminal and go to your Craft project:
```shell
cd /path/to/project
```

2. Then tell Composer to require the plugin, and Craft to install it:
```shell
composer require verbb/many-to-many && php craft plugin/install manytomany
```

## First Steps

Many to Many works alongside a Craft relation field you already have, so the first thing to do is decide which relationship you want authors to edit from both sides. [Creating Your First Relationship](creating-your-first-relationship.md) walks through pairing a Recipes section with an Ingredients section from start to finish.
