<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\ViewModel;

use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;
use Yireo\HyvaWithoutGraphQl\ViewModel\Endpoints;

class EndpointsTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function getEndpoints(): array
    {
        return [
            'customer reviews' => ['getCustomerReviewsUrl', 'hyva-without-graphql/reviews/customer'],
            'save review' => ['getSaveReviewUrl', 'hyva-without-graphql/reviews/save'],
            'products by SKUs' => ['getProductsBySkusUrl', 'hyva-without-graphql/products/skus'],
            'slider products' => ['getSliderProductsUrl', 'hyva-without-graphql/products/slider'],
        ];
    }

    /**
     * @dataProvider getEndpoints
     */
    public function testEndpointUsesModuleRoute(string $method, string $route): void
    {
        $url = $this->createMock(UrlInterface::class);
        $url->expects($this->once())->method('getUrl')->with($route)
            ->willReturn('https://example.com/' . $route . '/');

        $this->assertSame('https://example.com/' . $route . '/', (new Endpoints($url))->$method());
    }
}
