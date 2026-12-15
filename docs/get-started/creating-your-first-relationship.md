# Creating Your First Relationship

This walkthrough pairs two sections so editors can manage the same relationship from either one. Suppose your site has Recipes and Ingredients sections, with handles `recipes` and `ingredients`. Editors already choose ingredients when they write a recipe, and now you want them to open an ingredient and see, add or remove the recipes that use it.

Many to Many doesn't store a second copy of the relationship. A normal Craft Entries field on each recipe stores which ingredients it uses, and a Many to Many field on each ingredient shows and edits that same field from the other side. When an editor changes the Many to Many field, the recipes they added or removed are updated and saved.

## Create the Relation Field

If your recipes don't already have one, go to **Settings → Fields** and create an Entries field called **Related Ingredients** with the handle `relatedIngredients`. Under **Sources**, choose the Ingredients section. Add the field to the Recipes entry type's field layout.

This field owns the relationship. Its order is the order editors arrange ingredients in on a recipe, and it's the field Craft queries when templates use `relatedTo()`.

## Create the Many to Many Field

Create a second field called **Related Recipes** with the handle `relatedRecipes`, and choose **Many to Many** as its field type. Fill in its settings:

1. Set **Linked Element Type** to **Entries**, because the elements that own the relation field are entries.
2. Set **Linked Section** to **Recipes**, the section whose entries have the Related Ingredients field.
3. Set **Associated Field** to **Related Ingredients**.

Save the field, then add it to the Ingredients entry type's field layout. The remaining settings are optional, and [Many to Many Fields](../feature-tour/many-to-many-fields.md) explains each one.

## Try It From Both Sides

Open a recipe, select an ingredient in Related Ingredients, and save. Then open that ingredient. The recipe appears in its Related Recipes field.

Now add a second recipe from the ingredient's side and save it. Open that recipe and you'll see the ingredient in its Related Ingredients field, added to the end of the list (or the start, if the field's **Default Placement** setting says so). Removing a recipe from the ingredient removes the ingredient from that recipe in the same way.

To see the relationship on the front end, [Displaying Related Elements](../template-guides/displaying-related-elements.md) shows how to output an ingredient's recipes in a template.
