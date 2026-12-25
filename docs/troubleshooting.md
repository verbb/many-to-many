# Troubleshooting

## Related Elements Don't Appear in Templates

Templates and GraphQL only return live related elements, which means enabled elements whose post date has passed and, where the type has one, whose expiry date hasn't. A disabled or scheduled recipe still shows in the control panel field, so editors can manage it, but it won't appear on the front end until it's live. Check the related element's status if one is missing.

If none appear, check that the field's **Associated Field** is the relation field that actually holds the relationship, and that **Linked Section** (or the matching setting for your element type) is the section those elements belong to.

## Editors Can't Reorder Related Elements

A Many to Many field shows related elements without drag handles. The order of a relationship belongs to the associated field on each related element, such as the order of ingredients on a recipe, so there's no separate order to save on the other side. Use **Sort Related Elements** to choose how the related elements are listed, or reorder them on the associated field where the order is stored.

## A Field Says It Can't Store the Relationship

The error "One or more selected elements cannot store this relationship." means at least one selected element's field layout doesn't include the associated field. This happens when a section has several entry types and only some of them have the field. Add the associated field to every entry type editors can select, or use **Linked Entry Types** to limit the field to the types that have it.

## The Associated Field Isn't Listed

The **Associated Field** setting only lists relation fields that aren't translatable. Many to Many writes one relationship across every site, so a relation field set to manage relations per site can't be used. Change the relation field's translation setting, or choose a different field.

## A Field Handle Doesn't Work in Element Queries

A Many to Many field with the handle `events` can't be used as a query parameter, such as `.events(':notempty:')`, because the name clashes with an existing method on Craft's element queries. The field still works in templates and GraphQL. Give the field a different handle, such as `relatedEvents`, if you need to query by it.

## Applying a Draft Fails With a Permission Error

When a draft is applied, Many to Many checks the permissions of the person who chose the selection on the draft. If that person has since lost access to the related elements, or their account has been suspended, the draft can't be applied. Ask someone with access to open the draft, change the field's selection, save the draft, then change the selection back and save again. The draft can then be applied. Saving the draft without touching the field isn't enough, because Craft only submits the fields that have changed.
