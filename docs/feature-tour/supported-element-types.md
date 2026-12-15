# Supported Element Types

A Many to Many field can link to elements that own a relation field. The linked element type and the element the Many to Many field sits on can be different types, such as users choosing categories, or the same type, such as articles relating to other articles.

| Linked Element Type | Linked source | Notes |
| --- | --- | --- |
| Entries | A section | Can be limited to particular entry types with **Linked Entry Types**. |
| Categories | A category group | |
| Users | A user group, or all users | |
| Assets | A volume | |
| Commerce products | A product type | Available when Craft Commerce is installed and enabled. |
| Events | An event type | Available when Verbb Events is installed and enabled. |

Each linked element type only offers live elements to templates and GraphQL, which means enabled elements whose post date has passed and, where the type has one, whose expiry date hasn't. In the control panel, editors also see disabled and scheduled elements, so they can manage those relationships too.

## Users and Categories

A common pairing is letting people choose interests, where each user has a Categories field called Interests. A Many to Many field on the Interests category group, with **Linked Element Type** set to **Users**, lists everyone who chose each category. Editors can add or remove people from the category, and each user's Interests field updates to match.

## Assets

To see where an image is used, add a Many to Many field to a volume's field layout, linked to the section whose entries have an Assets field. Editors looking at the asset see each entry that uses it, and can attach the asset to another entry from there.

## Commerce Products

With Craft Commerce, a Many to Many field can link to products of one product type. A store whose products have a Categories field can add a Many to Many field to that category group, so each category shows its products and editors can add products to it from the category.

## Events

With Verbb Events, a Many to Many field can link to events of one event type. Events that have an Entries field listing speakers can be managed from each speaker's entry.

## Other Element Types

Plugins can add support for their own element types. [Custom Relation Sources](../developers/custom-relation-sources.md) explains how.
