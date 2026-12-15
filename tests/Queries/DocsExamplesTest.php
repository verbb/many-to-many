<?php

use craft\helpers\Gql as GqlHelper;

/**
 * The Twig and GraphQL examples in the docs, run against the fixtures. Use cases stand in for ingredients and
 * products for recipes, with `products` as the Many to Many field and `useCases` as the associated field.
 */
function mtmRenderSite(string $template, array $variables = []): string
{
    $view = Craft::$app->getView();
    $mode = $view->getTemplateMode();
    $view->setTemplateMode(\craft\web\View::TEMPLATE_MODE_SITE);

    try {
        return trim(preg_replace('/\s+/', ' ', $view->renderString($template, $variables)));
    } finally {
        $view->setTemplateMode($mode);
    }
}

it('lists and counts related elements as the template guide shows', function() {
    $useCase = mtmUseCase();
    mtmEntry('products', 'product', 'Pesto', [], ['useCases' => [$useCase->id]]);
    mtmEntry('products', 'product', 'Margherita Pizza', [], ['useCases' => [$useCase->id]]);
    $empty = mtmUseCase();

    $template = '<ul>{% for recipe in entry.products %}<li>{{ recipe.title }}</li>{% else %}<li>No recipes use this ingredient yet.</li>{% endfor %}</ul><p>Used in {{ entry.products|length }} recipes.</p>';

    expect(mtmRenderSite($template, ['entry' => mtmFresh($useCase)]))->toContain('<li>Pesto</li>', '<li>Margherita Pizza</li>', 'Used in 2 recipes.')
        ->and(mtmRenderSite($template, ['entry' => mtmFresh($empty)]))->toContain('No recipes use this ingredient yet.', 'Used in 0 recipes.');
});

it('eager loads related elements and counts in Twig as the template guide shows', function() {
    $useCase = mtmUseCase();
    mtmProduct([], ['useCases' => [$useCase->id]]);
    mtmProduct([], ['useCases' => [$useCase->id]]);

    $template = "{% set ingredients = craft.entries().id(id).with([['products', { count: true }]]).all() %}{% for ingredient in ingredients %}{{ ingredient.getEagerLoadedElementCount('products') }}{% endfor %}|{% for ingredient in craft.entries().id(id).with(['products']).all() %}{{ ingredient.products|length }}{% endfor %}";

    expect(mtmRenderSite($template, ['id' => $useCase->id]))->toBe('2|2');
});

it('filters by :notempty: and queries with relatedTo as the template guide shows', function() {
    $used = mtmUseCase();
    $unused = mtmUseCase();
    mtmProduct([], ['useCases' => [$used->id]]);

    $template = "{{ craft.entries().id(ids).products(':notempty:').ids()|join(',') }}|{{ craft.entries().id(ids).products(':empty:').ids()|join(',') }}|{{ craft.entries().section('products').relatedTo({ targetElement: entry, field: 'useCases' }).orderBy('postDate desc').limit(3).count() }}";

    expect(mtmRenderSite($template, ['ids' => [$used->id, $unused->id], 'entry' => mtmFresh($used)]))->toBe("$used->id|$unused->id|1");
});

it('filters related elements with a GraphQL search argument as the GraphQL page shows', function() {
    $useCase = mtmUseCase();
    $pizza = mtmEntry('products', 'product', 'Margherita Pizza', [], ['useCases' => [$useCase->id]]);
    mtmEntry('products', 'product', 'Pesto', [], ['useCases' => [$useCase->id]]);
    Craft::$app->getSearch()->indexElementAttributes($pizza);

    $result = Craft::$app->getGql()->executeQuery(GqlHelper::createFullAccessSchema(), sprintf('{ entry(id: %d) { ... on useCase_Entry { products(search: "title:Pizza*") { title } } } }', $useCase->id));

    expect($result['errors'] ?? [])->toBe([])
        ->and($result['data']['entry']['products'])->toBe([['title' => 'Margherita Pizza']]);
});
