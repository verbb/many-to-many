<?php
namespace verbb\manytomany\sources;

use verbb\manytomany\base\RelationSource;

use Craft;
use craft\db\Query;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Gql;

use craft\commerce\Plugin as Commerce;
use craft\commerce\db\Table as CommerceTable;
use craft\commerce\elements\Product;
use craft\commerce\gql\arguments\elements\Product as ProductArguments;
use craft\commerce\gql\interfaces\elements\Product as ProductInterface;
use craft\commerce\gql\resolvers\elements\Product as ProductResolver;

/**
 * Commerce products as the elements that own the associated field. Only registered when Commerce is enabled.
 */
class CommerceProductSource extends RelationSource
{
    // Public Methods
    // =========================================================================

    public function elementType(): string
    {
        return Product::class;
    }

    public function label(): string
    {
        return Craft::t('commerce', 'Products');
    }

    public function sourceType(): string
    {
        return 'productType';
    }

    public function sourceLabel(): string
    {
        return Craft::t('manytomany', 'Linked Product Type');
    }

    public function sourceInstructions(): string
    {
        return Craft::t('manytomany', 'Choose the product type containing the products that own the associated field.');
    }

    public function sourceOptions(): array
    {
        $options = [];

        foreach (Commerce::getInstance()->getProductTypes()->getAllProductTypes() as $productType) {
            $options[$productType->uid] = $productType->name;
        }

        return $options;
    }

    public function sourceExists(string $sourceValue): bool
    {
        return Commerce::getInstance()->getProductTypes()->getProductTypeByUid($sourceValue) !== null;
    }

    public function defaultSelectionLabel(): string
    {
        return Craft::t('commerce', 'Add a product');
    }

    public function selectorSources(string $sourceValue): array
    {
        return ["productType:$sourceValue"];
    }

    public function getEagerLoadingGqlConditions(string $sourceValue): ?array
    {
        if (!in_array($sourceValue, Gql::extractAllowedEntitiesFromSchema()['productTypes'] ?? [], true)) {
            return null;
        }

        $productTypeId = $this->_productTypeId($sourceValue);

        return $productTypeId ? ['typeId' => [$productTypeId]] : null;
    }

    public function gqlInterface(): string
    {
        return ProductInterface::class;
    }

    public function gqlArguments(): string
    {
        return ProductArguments::class;
    }

    public function gqlResolver(): string
    {
        return ProductResolver::class;
    }

    public function applySource(ElementQueryInterface $query, string $sourceValue): void
    {
        $query->typeId($this->_productTypeId($sourceValue) ?? 0);
    }


    // Protected Methods
    // =========================================================================

    protected function _sourceCriteria(string $sourceValue): array
    {
        return ['typeId' => $this->_productTypeId($sourceValue) ?? 0];
    }

    protected function _applyExistsSource(Query $query, string $sourceValue, string $namespace): void
    {
        $elementsAlias = "elements_$namespace";
        $productsAlias = "products_$namespace";
        $currentTimeDb = $this->_currentTimeDb();

        // Products are live between their post and expiry dates, like entries.
        $query
            ->innerJoin([$productsAlias => CommerceTable::PRODUCTS], "[[$productsAlias.id]] = [[$elementsAlias.id]]")
            ->andWhere(["$productsAlias.typeId" => $this->_productTypeId($sourceValue) ?? 0])
            ->andWhere(['<=', "$productsAlias.postDate", $currentTimeDb])
            ->andWhere([
                'or',
                ["$productsAlias.expiryDate" => null],
                ['>', "$productsAlias.expiryDate", $currentTimeDb],
            ]);
    }


    // Private Methods
    // =========================================================================

    private function _productTypeId(string $sourceValue): ?int
    {
        return Commerce::getInstance()->getProductTypes()->getProductTypeByUid($sourceValue)?->id;
    }
}
