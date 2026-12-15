# Queries

Many to Many fields are available through Craft's own GraphQL queries. There's no separate query to enable. Include the field's section or group, its entry type and the linked source in your GraphQL schema, and the field appears on the element's GraphQL type like any relation field.

## Query a Many to Many Field

This query fetches ingredients with the recipes that use them, assuming ingredient entries have a Many to Many field with the handle `relatedRecipes`:

```graphql
{
  entries(section: "ingredients") {
    title
    ... on ingredient_Entry {
      relatedRecipes {
        title
        url
      }
    }
  }
}
```

```json
{
  "data": {
    "entries": [
      {
        "title": "Basil",
        "relatedRecipes": [
          { "title": "Pesto", "url": "https://example.com/recipes/pesto" },
          { "title": "Margherita Pizza", "url": "https://example.com/recipes/margherita-pizza" }
        ]
      }
    ]
  }
}
```

Craft names the GraphQL type after the entry type's handle, so replace `ingredient_Entry` with the type name for your entry type. The field returns the GraphQL interface of its linked element type, such as `EntryInterface` for entries or `UserInterface` for users, so you can request any field that type supports.

## Filter the Related Elements

The field accepts the same arguments as a query for its linked element type. This returns only the related recipes whose title includes "Pizza":

```graphql
{
  entry(slug: "basil") {
    ... on ingredient_Entry {
      relatedRecipes(search: "title:Pizza*") {
        title
      }
    }
  }
}
```

## Count the Related Elements

Use Craft's `_count` field to get how many related elements there are without fetching them:

```graphql
{
  entries(section: "ingredients") {
    title
    _count(field: "relatedRecipes")
  }
}
```

```json
{
  "data": {
    "entries": [
      { "title": "Basil", "_count": 2 }
    ]
  }
}
```

## What Each Request Can See

A schema can only return related elements from sources it has access to. When a request is authenticated as a user, the related elements are also limited to the ones that user is allowed to view.
