# Displaying Related Elements

A Many to Many field returns its related elements directly, so you can loop over them in a template like any relation field. The examples on this page use the Recipes and Ingredients pair from [Creating Your First Relationship](../get-started/creating-your-first-relationship.md), where ingredient entries have a Many to Many field with the handle `relatedRecipes`.

## List an Element's Related Elements

Put this in your ingredient entry template, where `entry` is the ingredient being viewed:

```twig
<h2>Recipes Using {{ entry.title }}</h2>

<ul>
    {% for recipe in entry.relatedRecipes %}
        <li><a href="{{ recipe.url }}">{{ recipe.title }}</a></li>
    {% else %}
        <li>No recipes use this ingredient yet.</li>
    {% endfor %}
</ul>
```

Each recipe that uses the ingredient becomes a list item linking to the recipe. Only live recipes are included, so a disabled or scheduled recipe doesn't appear until it's published. The list follows the field's **Sort Related Elements** setting.

To show how many there are, count the field's value with Twig's `length` filter:

```twig
<p>Used in {{ entry.relatedRecipes|length }} recipes.</p>
```

## Load Related Elements for Many Elements at Once

When a page lists several ingredients, eager-load the field. Craft then fetches every ingredient's recipes together, instead of running another query for each ingredient:

```twig
{% set ingredients = craft.entries()
    .section('ingredients')
    .with(['relatedRecipes'])
    .all() %}

{% for ingredient in ingredients %}
    <h2>{{ ingredient.title }}</h2>

    <ul>
        {% for recipe in ingredient.relatedRecipes %}
            <li>{{ recipe.title }}</li>
        {% else %}
            <li>No related recipes.</li>
        {% endfor %}
    </ul>
{% endfor %}
```

The output is the same as loading each ingredient's recipes on its own, in the same order.

If you only need the number of recipes, eager-load a count instead of the recipes themselves:

```twig
{% set ingredients = craft.entries()
    .section('ingredients')
    .with([
        ['relatedRecipes', { count: true }],
    ])
    .all() %}

{% for ingredient in ingredients %}
    <p>{{ ingredient.title }} is used in {{ ingredient.getEagerLoadedElementCount('relatedRecipes') }} recipes.</p>
{% endfor %}
```

## Find Elements With or Without Related Elements

The field supports Craft's `:empty:` and `:notempty:` query values. This finds the ingredients that at least one live recipe uses:

```twig
{% set usedIngredients = craft.entries()
    .section('ingredients')
    .relatedRecipes(':notempty:')
    .all() %}
```

Use `.relatedRecipes(':empty:')` to find the ingredients no live recipe uses, such as ones you might tidy up. Other values aren't supported as query conditions for the field. To find ingredients related to a particular recipe, use Craft's `relatedTo()` parameter instead.

## Query the Relationship Without the Field

Because the relationship is stored on each recipe's Related Ingredients field, Craft's `relatedTo()` parameter finds the same recipes. This is useful when you need different criteria from the field's, such as a limit or a different order:

```twig
{% set latestRecipes = craft.entries()
    .section('recipes')
    .relatedTo({
        targetElement: entry,
        field: 'relatedIngredients',
    })
    .orderBy('postDate desc')
    .limit(3)
    .all() %}

<ul>
    {% for recipe in latestRecipes %}
        <li>{{ recipe.title }}</li>
    {% endfor %}
</ul>
```

This lists the three most recent recipes that use the ingredient.
