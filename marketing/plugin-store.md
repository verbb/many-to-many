Many to Many lets authors edit a relationship from either side. Craft's relation fields work in one direction, so a recipe can list its ingredients but an ingredient can't show or change the recipes that use it. Add a Many to Many field to the ingredient and editors can see those recipes, add new ones and remove old ones without leaving the entry they're working on.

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
