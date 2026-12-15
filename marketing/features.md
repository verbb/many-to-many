<!-- feature-intro -->
Many to Many keeps element relationships editable from either side. Connect related content once, then let authors manage the association from whichever element they're already working on.
<!-- feature-intro-end -->

<!-- feature-section media-size="large" media-shadow="false" -->
## Two-way relationships

Craft's relation fields only point one way. A recipe can list its ingredients, but open an ingredient and there's no sign of the recipes that use it. Add a Many to Many field to the ingredient and editors can see those recipes, add another or remove one, right from the entry they're already editing. Entries, categories, users, assets, Craft Commerce products and [Events](/craft-plugins/events) can all take part, with a section, group, volume or type keeping each selection focused.

![An ingredient entry connected to two related recipes.](../screenshots/many-to-many-source.png)

<!-- feature-section-end -->

<!-- feature-section media-size="large" media-shadow="false" -->
## Native Craft relations

There's only ever one relationship. The Many to Many field edits the native Craft relation field on the other side, so templates, element queries, eager loading and GraphQL keep using the patterns you already know, and nothing needs syncing.

![A recipe entry showing the ingredients related from the other side.](../screenshots/many-to-many-destination.png)
<!-- feature-section-end -->

<!-- feature-grid -->
- :icon[adjustments] **Choose what can be picked** Narrow the selector by entry type or with Craft's condition builder, and set minimum and maximum relations. The rules are checked again on save.
- :icon[layout-cards] **Show it the way editors expect** List or card views, sorting by title or date, inline search, and a read-only mode for relationships managed elsewhere.
- :icon[lock] **Respect every permission** Editors can only change elements they're allowed to save, and relationships they can't see are left untouched.
- :icon[file-pencil] **Drafts stay drafts** Changes made on a draft, including on nested entries, wait until the draft is applied, and are checked against the person who made them.
- :icon[list-numbers] **Leave the other side alone** Only the elements whose relationship changed are saved, keeping their existing order and their disabled or scheduled relations.
- :icon[chart-bar] **Count and sort** Count related elements in Twig or GraphQL, and sort element indexes by how many each one has.
<!-- feature-grid-end -->

<!-- feature-section -->
## Ready for your own element types

Developers can set relationships from modules and console commands, reject or react to changes with events, and register their own element types so a plugin's elements work with Many to Many fields too.
<!-- feature-section-end -->
