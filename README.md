<p align="center"><img src="https://assets.verbb.io/plugins/many-to-many/many-to-many-icon.svg" width="100" height="100" alt="Many to Many icon"></p>
<h1 align="center">Many to Many for Craft CMS</h1>

Many to Many is a Craft CMS plugin that lets authors edit a relationship from either side. Craft's relation fields work in one direction, so a recipe can list its ingredients but an ingredient can't show or change the recipes that use it. Add a Many to Many field to the ingredient and editors can see those recipes, add new ones and remove old ones without leaving the entry they're working on.

There's still only one relationship. The Many to Many field edits the native Craft relation field on the other elements, so templates, `relatedTo()` queries, eager loading and GraphQL work exactly as they do for any Craft relation.

## Features

- Add or remove relationships from the element that's being related to, using Craft's familiar element selector.
- Store every relationship in the paired Craft relation field, with no second copy to keep in sync.
- Change only the elements whose relationship changed, keeping their existing order and their disabled or scheduled relations.
- Limit what editors can choose by section, group, volume, entry type, Craft's condition builder, and minimum and maximum relations.
- Show related elements as a list or cards, sorted by title or date, or as a read-only view.
- Respect each editor's permissions on the elements they change, and hide the ones they can't see.
- Keep changes on drafts, including drafts of nested entries, until the draft is applied.
- Display, eager-load, count and query related elements in Twig and GraphQL.
- Set relationships from modules and console commands, and hook into changes with events.
- Add support for other element types from your own plugin or module.

## Element Types

- Assets
- Categories
- Entries
- [Events](https://verbb.io/craft-plugins/events)
- Products in [Craft Commerce](https://craftcms.com/commerce)
- Users

## Documentation

Visit the [Many to Many Plugin page](https://verbb.io/craft-plugins/many-to-many) for all documentation, guides, pricing and developer resources.

## Credit & Thanks

Originally created by [Oberon](https://www.oberon.nl) and [page.works](https://www.page.works).

## Support

Get in touch with us via the [Many to Many Support page](https://verbb.io/craft-plugins/many-to-many/support) or by [creating a GitHub issue](https://github.com/verbb/many-to-many/issues).

## Sponsor

Many to Many is licensed under the MIT license, so it will always be free and open source. If you'd like to support it anyway, you can [sponsor its development](https://github.com/sponsors/verbb).

<h2></h2>

<a href="https://verbb.io" target="_blank">
    <img width="101" height="33" src="https://verbb.io/assets/img/verbb-pill.svg" alt="Verbb">
</a>
