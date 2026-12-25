# Many to Many Fields

A Many to Many field lets editors manage a Craft relation from the element it points to. Craft's own relation fields only work in one direction. An Entries field on a recipe lists the recipe's ingredients, but nothing on the ingredient shows which recipes use it, so an editor working on an ingredient has to find and open every recipe to change the relationship. A Many to Many field on the ingredient shows those recipes and lets the editor add or remove them from there.

The field works as a pair with a relation field you already have, which Many to Many calls the associated field. The associated field stays the only place the relationship is stored. When an editor saves a Many to Many field, Many to Many works out which elements were added or removed, adds or removes the current element on each one's associated field, and saves only those elements. Elements whose relationship didn't change aren't touched.

[Creating Your First Relationship](../get-started/creating-your-first-relationship.md) builds a complete pair step by step. This page explains each setting and how the field behaves once it's in use.

## Linking the Field to a Relation

Three settings connect a Many to Many field to its associated field.

**Linked Element Type** is the type of element that owns the associated field, such as Entries for recipes or Users for people who have chosen their interests. [Supported Element Types](supported-element-types.md) lists every type you can choose.

The setting below it changes with the element type. For entries it's **Linked Section**, for categories **Linked Category Group**, for users **Linked User Group** (or all users), for assets **Linked Volume**, and so on. Editors can only choose elements from this source.

**Associated Field** is the relation field on those elements. It must be a relation field, such as an Entries, Categories, Users or Assets field, and it must relate to the type of element you add the Many to Many field to. A Many to Many field on ingredient entries needs an associated field that selects entries. The associated field also can't be translatable, because Many to Many writes one relationship for every site.

When the linked source is a section, **Linked Entry Types** can limit editors to particular entry types within it. A Homes section might hold House Type entries at the top level and Listing entries beneath them. Choosing only House Type stops editors relating a listing by mistake, both in the element selector and when the field is saved.

## Choosing What Editors Can Select

**Min Relations** and **Max Relations** set how many elements an editor can choose when they choose any. A Use Case that belongs to exactly one Product can set Max Relations to 1. An empty selection is always allowed unless the field is marked required in its field layout.

Max Relations limits this side of the relationship. The associated field's own Max Relations is checked too, so an editor can't add a recipe whose Related Ingredients field is already full.

**Selectable Elements** narrows the choice further with Craft's condition builder, such as only entries with a particular author or a category set. The rules apply to the element selector and are checked again when the field is saved, so a value saved from code or a crafted request can't add an element the rules exclude. The available rules depend on the linked element type. If you change the element type, save the field and reopen it to see the rules for the new type.

**Allow self relations** matters when the linked elements are the same type as the element the field is on, such as a Related Articles field pairing articles with articles. It's off by default, so an entry can't be related to itself.

## How the Field Looks to Editors

**Selection Label** replaces the text on the button editors click to add elements.

**View Mode** shows the selected elements as a list, an inline list, cards or a card grid, the same options as Craft's own relation fields. **Show the search input** adds Craft's inline search to the selector when the linked source supports it.

**Sort Related Elements** controls the order the related elements appear in, both in the field and in your templates. **Default** uses the element type's usual order, **Title** sorts alphabetically, and **Newest first** and **Oldest first** sort by when each element was created. This only changes how the elements are listed. The relationship has no order of its own on this side, because the order lives on each element's associated field, so editors can't drag elements into a custom order in a Many to Many field.

**Read-only** shows the related elements without letting editors change them from this field. Use it when one side should be the only place a relationship is managed, but editors still need to see it from the other. Code and the associated field itself can still change the relationship.

## Permissions

Many to Many checks the editor's permissions on every element whose associated field it would change. To add or remove a recipe from an ingredient, the editor must be allowed to view and save that recipe. If they can't, the save is rejected with an error on the field and nothing is changed.

The associated field's conditions in its field layout count too. If the field is hidden from someone, or set so they can't edit it, using a condition about the person (such as their user group), they can't change it from the Many to Many side either. Conditions about the element itself, such as showing the field only for one entry type, don't affect Many to Many.

Elements an editor can't view are hidden from them in the field, and saving the field leaves those relationships untouched. An editor who can only see their own recipes can manage those without removing anyone else's.

If any selected element can't be changed, the whole save is rejected rather than saving part of the change. When a related element fails its own validation as it's saved, such as a number field that's above its maximum, the error on the field names that element so the editor can fix it and try again. An empty required field on a related element doesn't stop the save.

## Element Indexes

A Many to Many field can be shown as a column in an element index, listing the related elements for each row. It can also be chosen from the index's sort menu, which sorts elements by how many related elements they have.
