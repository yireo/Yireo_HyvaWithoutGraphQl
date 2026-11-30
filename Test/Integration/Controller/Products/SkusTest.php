<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Integration\Controller\Products;

use Laminas\Http\Header\HeaderInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Registry;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * @magentoAppArea frontend
 */
class SkusTest extends AbstractController
{
    private const SKU_WITHOUT_CATEGORY = 'hwg-product-without-category';

    /**
     * The price index is only updated after a committed transaction, so DB isolation is disabled.
     *
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testKnownSkuIsReturnedInGraphQlShape(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['skus' => 'simple']);
        $this->dispatch('hyva-without-graphql/products/skus');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());

        $data = json_decode($response->getBody(), true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('items', $data);
        $this->assertCount(1, $data['items']);

        $item = $data['items'][0];
        $this->assertSame('simple', $item['sku']);
        $this->assertArrayHasKey('url_key', $item);
        $this->assertArrayHasKey('url_suffix', $item);
        $this->assertArrayHasKey('url', $item['small_image']);
        $this->assertArrayHasKey('label', $item['small_image']);
        $this->assertArrayHasKey('value', $item['price_range']['minimum_price']['regular_price']);
        $this->assertArrayHasKey('currency', $item['price_range']['minimum_price']['final_price']);
    }

    /**
     * The GraphQL products query also returns visible products that are not assigned to any category.
     *
     * @magentoDbIsolation disabled
     */
    public function testProductWithoutCategoryIsReturned(): void
    {
        $productRepository = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class);
        $product = $this->createProductWithoutCategory();

        try {
            /** @var HttpRequest $request */
            $request = $this->getRequest();
            $request->setMethod(HttpRequest::METHOD_GET);
            $request->setParams(['skus' => self::SKU_WITHOUT_CATEGORY]);
            $this->dispatch('hyva-without-graphql/products/skus');

            /** @var HttpResponse $response */
            $response = $this->getResponse();
            $data = json_decode($response->getBody(), true);
            $this->assertSame([self::SKU_WITHOUT_CATEGORY], array_column($data['items'], 'sku'));
        } finally {
            $registry = Bootstrap::getObjectManager()->get(Registry::class);
            $registry->unregister('isSecureArea');
            $registry->register('isSecureArea', true);
            $productRepository->delete($product);
            $registry->unregister('isSecureArea');
        }
    }

    private function createProductWithoutCategory(): ProductInterface
    {
        $objectManager = Bootstrap::getObjectManager();

        /** @var Product $product */
        $product = $objectManager->create(ProductInterfaceFactory::class)->create();
        $product->setTypeId(Type::TYPE_SIMPLE)
            ->setAttributeSetId($product->getDefaultAttributeSetId())
            ->setWebsiteIds([1])
            ->setSku(self::SKU_WITHOUT_CATEGORY)
            ->setName('Product Without Category')
            ->setUrlKey('hwg-product-without-category')
            ->setPrice(10)
            ->setVisibility(Visibility::VISIBILITY_BOTH)
            ->setStatus(Status::STATUS_ENABLED)
            ->setStockData(['use_config_manage_stock' => 1, 'qty' => 100, 'is_in_stock' => 1]);

        return $objectManager->get(ProductRepositoryInterface::class)->save($product);
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Catalog/_files/multiple_products.php
     */
    public function testPageSizeKeepsRequestedSkuOrder(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['skus' => 'does-not-exist,simple3,simple2,simple1', 'page_size' => '1']);
        $this->dispatch('hyva-without-graphql/products/skus');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());

        $data = json_decode($response->getBody(), true);
        $this->assertSame(['simple2'], array_column($data['items'], 'sku'));
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Catalog/_files/multiple_products.php
     */
    public function testCaseMismatchedSkuDoesNotTakeAnEmptySlot(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['skus' => 'SIMPLE2,simple1', 'page_size' => '1']);
        $this->dispatch('hyva-without-graphql/products/skus');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());

        $data = json_decode($response->getBody(), true);
        $this->assertSame(['simple2'], array_column($data['items'], 'sku'));
    }

    public function testUnknownSkuReturnsEmptyList(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['skus' => 'does-not-exist']);
        $this->dispatch('hyva-without-graphql/products/skus');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $this->assertSame(['items' => []], json_decode($response->getBody(), true));
    }

    public function testResponseIsNotCacheable(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['skus' => 'does-not-exist']);
        $this->dispatch('hyva-without-graphql/products/skus');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $header = $response->getHeader('Cache-Control');
        $this->assertInstanceOf(HeaderInterface::class, $header);
        $this->assertStringContainsString('no-store', $header->getFieldValue());
    }

    /**
     * @magentoConfigFixture default_store yireo_hyva_without_graph_ql/settings/enabled 0
     */
    public function testDisabledModuleReturnsNotFound(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['skus' => 'simple']);
        $this->dispatch('hyva-without-graphql/products/skus');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(404, $response->getHttpResponseCode());
    }
}
