# Changelog

## 4.1.1 - 2026-12-28

### Changed
- Updated the frontend build toolchain to Vite 8.4.6.

### Fixed
- Fixed relations being lost when they’re chosen in a new Matrix entry and the entry it’s in already exists. They’re now only added once that entry’s draft is applied. In drafts saved before this update, choose the relations again.

## 4.1.0 - 2026-12-19

### Added
- Added support for Commerce products ([#16](https://github.com/verbb/many-to-many/issues/16)).
- Added support for Verbb Events events ([#29](https://github.com/verbb/many-to-many/issues/29)).
- Added a Read-only setting, to show related elements without letting authors change them from the Many to Many field.
- Added a Min Relations setting.
- Added a Selectable Elements setting, to limit which elements can be related using Craft’s condition builder.
- Added a Sort Related Elements setting, to show related elements by title, newest or oldest.
- Added Show the search input and Allow self relations settings, to match Craft’s relation fields.
- Added the ability to sort element indexes by a Many to Many field, using the number of related elements.
- Added `ManyToMany::$plugin->getRelations()->setRelatedElements()` for setting a Many to Many relationship in code.
- Added `Relations::EVENT_BEFORE_SAVE_RELATIONSHIP` and `Relations::EVENT_AFTER_SAVE_RELATIONSHIP` events, including the ability to reject a change.
- Added `RelationSources::EVENT_REGISTER_RELATION_SOURCE_TYPES` so plugins can add support for other element types.

### Changed
- Many to Many now requires Craft 5.9 or later.
- Rewrote the documentation, with new pages covering setup, supported element types, drafts, templating, GraphQL, events, custom relation sources and setting relationships in code.
- Setting a Many to Many field’s value in code (for example with `setFieldValue()`) and saving the element now updates the relationship. Previously the value was ignored. Permissions are checked for the signed-in user, and console requests without one are trusted.
- New relations added from the Many to Many side now follow the associated field’s Default Placement setting.
- Relations added from the Many to Many side now respect the associated field’s Max Relations setting.
- When a related element can’t be saved, the error now appears on the Many to Many field instead of the related element.
- Changes made from the Many to Many side now respect the visibility and editable conditions set for people on the associated field in its field layout. If you hide or lock that field for some people and expect them to manage the relationship from the Many to Many side instead, they’ll now see a permission error. Conditions based on the element are still ignored.

### Deprecated
- Deprecated `verbb\manytomany\services\Service`. Use `verbb\manytomany\services\Relations` through `ManyToMany::$plugin->getRelations()` instead.
- Deprecated `ManyToMany::$plugin->getService()`. Use `getRelations()` instead.
- Deprecated `verbb\manytomany\sources\RelationSources`. Use `ManyToMany::$plugin->getRelationSources()` instead.
- Deprecated `verbb\manytomany\sources\RelationSourceInterface` and `verbb\manytomany\sources\AbstractRelationSource`. Use `verbb\manytomany\base\RelationSourceInterface` and `verbb\manytomany\base\RelationSource` instead.

## 4.0.10 - 2026-11-29

### Fixed
- Fixed a low-severity improper authorization vulnerability.
- Fixed a low-severity information disclosure vulnerability.
- Fixed Many to Many changes made to nested entries while editing their owner’s draft being lost when the draft was applied.
- Fixed a fatal error on Craft 5.0–5.8 caused by the view mode setting added in 4.0.8.

## 4.0.9 - 2026-10-22

### Changed
- Updated the frontend build toolchain to Vite 8.3.4.

## 4.0.8 - 2026-10-05

### Added
- Added maximum-relations and view-mode settings for Many to Many fields.
- Added optional entry-type restrictions for linked sections.
- Added two-way relationships for categories, users and assets alongside entries.

### Changed
- Replaced the CodeKit JavaScript build with Vite and moved field assets to `src/web`.
- Expanded usage documentation for templates, GraphQL and field constraints.
- Corrected product copy to describe entry relationships accurately.

### Fixed
- Fixed a medium-severity confused deputy vulnerability.
- Fixed a medium-severity information disclosure vulnerability.
- Fixed a medium-severity improper authorization vulnerability.
- Fixed `:empty:` and `:notempty:` field queries returning incorrect results for non-live relations.
- Fixed Many-to-Many selections being discarded after validation errors or when reopening drafts.
- Fixed deletion state being shared between multiple Many-to-Many fields.
- Prevented invalid Many-to-Many field configurations from being saved.
- Fixed eager-loaded Many-to-Many values returning entries in a different order.
- Fixed a PHP 8.4 deprecation warning.
- Improved eager loading and GraphQL performance for Many-to-Many fields.

## 4.0.7 - 2026-09-14

### Changed
- Updated documentation for clearer, more consistent guidance.

## 4.0.6 - 2026-08-10

### Fixed
- Fix Many-to-Many fields returning disabled related entries on the front end. #60.
- Fix PHP error when rendering Many-to-Many field previews with an `ElementCollection` value.

## 4.0.5 - 2026-07-27

### Fixed
- Fix eager loading Many-to-Many fields returning empty results.
- Fix required Many-to-Many fields failing validation on save.
- Fix GraphQL `:empty:` / `:notempty:` query arguments for Many-to-Many fields.

## 4.0.4 - 2025-11-29

### Fixed
- Fix a migration issue from Craft 4.

## 4.0.3 - 2025-09-16

### Fixed
- Fix normalization handling when field value is `null`. (thanks @stephenheron).

## 4.0.2 - 2025-02-05

### Fixed
- Craft 5 updates and fixes.

## 4.0.1 - 2024-09-07

### Added
- Add `valueType()` to field. (thanks @markhuot).

### Fixed
- Fix `getTableAttributeHtml` not using default CP rendering. (thanks @regularlabs).

## 4.0.0 - 2024-05-13

### Changed
- Now requires PHP `8.2.0+`.
- Now requires Craft `5.0.0+`.

## 3.0.5 - 2024-09-07

### Added
- Add `valueType()` to field. (thanks @markhuot).

### Fixed
- Fix `getTableAttributeHtml` not using default CP rendering. (thanks @regularlabs).

## 3.0.4 - 2023-10-05

### Fixed
- Fix GraphQL queries not allowing arguments on field.

## 3.0.3 - 2023-09-14

### Fixed
- Fix inverse relations not working.

## 3.0.2 - 2022-12-06

### Fixed
- Migrate field settings to uid instead of ids.

## 3.0.1 - 2022-11-30

### Fixed
- Fix fields not migrating to new package name correctly.

## 3.0.0 - 2022-11-24

### Changed
- Now requires PHP `8.0.2+`.
- Now requires Craft `4.0.0+`.

## 2.0.2 - 2022-12-06

### Fixed
- Migrate field settings to uid instead of ids.

## 2.0.1 - 2022-11-30

### Fixed
- Fix fields not migrating to new package name correctly.

## 2.0.0 - 2022-11-24

> {note} The plugin’s package name has changed to `verbb/many-to-many`. Many To Many will need be updated to 2.0 from a terminal, by running `composer require verbb/many-to-many && composer remove page-8/craft-manytomany`.

### Added
- Add GraphQL support for querying the field.
- Add “Selection Label” to field settings.
- Add preview in CP content index table. (thanks @svale).

### Changed
- Migration to `verbb/many-to-many`.
- Now requires Craft 3.7+.
- Update input.js to use boolean value. (thanks @matthisamoto).
- Refactor field to use `normalizeValue` so it has a proper value for front-end, control panel, element index, and GraphQL.

## 1.0.2.2 - 2018-05-17

### Fixed
- Injected Javascript HTML should reflect updated template HTML.

## 1.0.2.1 - 2018-05-15

### Added
- Update input template to better display elements.

## 0.1.2 - 2016-06-15

### Added
- Translatable text.

## 0.1.1

### Added
- Optimized the cache control. Instead of clearing all Entry types from the cache, just clears records related to the changed element.

## 0.1.0

### Added
- Initial Release.
