<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\Service;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceInfoInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\HyvaWithoutGraphQl\Service\ProductDataFormatter;

class ProductDataFormatterTest extends TestCase
{
    private Image&MockObject $image;
    private ProductDataFormatter $formatter;

    protected function setUp(): void
    {
        $this->image = $this->createMock(Image::class);
        $this->image->method('init')->willReturnSelf();
        $this->image->method('getUrl')->willReturn('https://example.com/media/image.jpg');

        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('create')->willReturn($this->image);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getCurrentCurrencyCode')->willReturn('EUR');

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with('catalog/seo/product_url_suffix', ScopeInterface::SCOPE_STORE, 1)
            ->willReturn('.html');

        $this->formatter = new ProductDataFormatter($imageFactory, $scopeConfig, $storeManager);
    }

    public function testFormatReturnsGraphQlProductShape(): void
    {
        $this->image->expects($this->once())->method('init')
            ->with($this->isInstanceOf(Product::class), 'product_small_image');

        $this->assertSame([
            'id' => 42,
            'sku' => '24-MB01',
            'name' => 'Joust Duffle Bag',
            'url_key' => 'joust-duffle-bag',
            'url_suffix' => '.html',
            'visibility' => 4,
            'status' => 1,
            'small_image' => [
                'url' => 'https://example.com/media/image.jpg',
                'label' => 'Small label',
            ],
            'price_range' => [
                'minimum_price' => [
                    'regular_price' => ['value' => 34.0, 'currency' => 'EUR'],
                    'final_price' => ['value' => 29.5, 'currency' => 'EUR'],
                ],
            ],
        ], $this->formatter->format($this->createProduct(['small_image_label' => 'Small label'])));
    }

    public function testImageLabelFallsBackToProductName(): void
    {
        $this->assertSame(
            ['url' => 'https://example.com/media/image.jpg', 'label' => 'Joust Duffle Bag'],
            $this->formatter->getImage($this->createProduct([]), 'product_small_image')
        );
    }

    public function testBaseImageUsesImageLabel(): void
    {
        $product = $this->createProduct(['image_label' => 'Base label', 'small_image_label' => 'Small label']);

        $this->assertSame('Base label', $this->formatter->getImage($product, 'product_base_image')['label']);
    }

    public function testFormatMultipleKeepsOrder(): void
    {
        $items = $this->formatter->formatMultiple([
            $this->createProduct([], '24-MB02'),
            $this->createProduct([], '24-MB01'),
        ]);

        $this->assertSame(['24-MB02', '24-MB01'], array_column($items, 'sku'));
    }

    /**
     * @param array<string, string> $labels
     * @param string $sku
     * @return Product
     */
    private function createProduct(array $labels, string $sku = '24-MB01'): Product
    {
        $data = $labels + ['url_key' => 'joust-duffle-bag'];

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(42);
        $product->method('getSku')->willReturn($sku);
        $product->method('getName')->willReturn('Joust Duffle Bag');
        $product->method('getVisibility')->willReturn(4);
        $product->method('getStatus')->willReturn(1);
        $product->method('getData')->willReturnCallback(
            static fn (string $key): mixed => $data[$key] ?? null
        );
        $product->method('getPriceInfo')->willReturn($this->createPriceInfo());

        return $product;
    }

    private function createPriceInfo(): PriceInfoInterface
    {
        $prices = ['regular_price' => 34.0, 'final_price' => 29.5];

        $priceInfo = $this->createMock(PriceInfoInterface::class);
        $priceInfo->method('getPrice')->willReturnCallback(
            function (string $priceCode) use ($prices): PriceInterface {
                $amount = $this->createMock(AmountInterface::class);
                $amount->method('getValue')->willReturn($prices[$priceCode]);

                $price = $this->createMock(PriceInterface::class);
                $price->method('getAmount')->willReturn($amount);

                return $price;
            }
        );

        return $priceInfo;
    }
}
