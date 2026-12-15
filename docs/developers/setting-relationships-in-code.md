# Setting Relationships in Code

Modules, plugins, console commands and queue jobs can change a Many to Many relationship the same way an editor does. Many to Many applies the same validation, permission checks and saving behaviour whichever way the change arrives.

## Set the Field Value and Save

Set the field to the elements, or element IDs, that should be related, then save the element. The relationship is written as part of the save:

```php
use Craft;
use craft\elements\Entry;

$ingredient = Entry::find()->section('ingredients')->slug('basil')->one();
$recipeIds = Entry::find()->section('recipes')->slug(['pesto', 'margherita-pizza'])->ids();

$ingredient->setFieldValue('relatedRecipes', $recipeIds);

if (!Craft::$app->getElements()->saveElement($ingredient)) {
    // The errors explain which recipes couldn't be related.
    $errors = $ingredient->getErrors('relatedRecipes');
}
```

The value is the complete selection. Basil ends up related to exactly Pesto and Margherita Pizza, so recipes missing from the list lose their relationship with it, and recipes already related are left alone. Only recipes whose relationship changes are saved.

Setting the field on a draft stores the selection on the draft, and it's applied when the draft is applied, as described in [Drafts & Revisions](../feature-tour/drafts-revisions.md).

## Set Relationships Without Saving the Element

To change the relationship without saving the element itself, use the relations service. This changes and saves only the related elements:

```php
use verbb\manytomany\ManyToMany;

$saved = ManyToMany::$plugin->getRelations()->setRelatedElements($ingredient, 'relatedRecipes', $recipeIds);

if (!$saved) {
    $errors = $ingredient->getErrors('relatedRecipes');
}
```

The element must already be saved and can't be a draft or revision. Pass a user as the fourth argument to check that user's permissions instead of the current user's.

## Permissions in Code

Changes made in code follow the permissions of whoever is signed in, the same as a control panel save. A front-end request that changes a relationship needs a signed-in user who can view and save every related element it changes. A request without a signed-in user can't change relationships.

Console commands and queue jobs usually run without a signed-in user. Many to Many treats those as trusted code and skips the permission checks, while still applying validation such as **Max Relations**, **Linked Entry Types** and **Selectable Elements**. If a console command should act as a particular person, sign them in first with `Craft::$app->getUser()->setIdentity($user)`, or pass the user to `setRelatedElements()`.
