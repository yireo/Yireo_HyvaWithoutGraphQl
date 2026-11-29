<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\ViewModel;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;
use Yireo\HyvaWithoutGraphQl\Model\SliderRequestNormalizer;
use Yireo\HyvaWithoutGraphQl\Model\SliderSignature;
use Yireo\HyvaWithoutGraphQl\ViewModel\SliderParameters;

class SliderParametersTest extends TestCase
{
    private SliderSignature $sliderSignature;
    private SliderParameters $sliderParameters;

    protected function setUp(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn('secret');
        $this->sliderSignature = new SliderSignature($deploymentConfig);
        $this->sliderParameters = new SliderParameters(new SliderRequestNormalizer(), $this->sliderSignature);
    }

    public function testParametersAreSigned(): void
    {
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock([
            'product_skus' => '24-MB01, 24-MB02',
            'page_size' => 4,
            'price_from' => 10,
            'product_filters' => 'color: { in: ["yellow"] }',
        ]));

        $this->assertSame('24-MB01,24-MB02', $parameters['skus']);
        $this->assertArrayHasKey(SliderSignature::SIGNATURE_PARAMETER, $parameters);
        $this->assertTrue($this->sliderSignature->verify(
            $this->simulateRequest($parameters),
            $parameters[SliderSignature::SIGNATURE_PARAMETER]
        ));
    }

    public function testPageSizeIsSentAsString(): void
    {
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock(['page_size' => 4]));

        $this->assertSame('4', $parameters['page_size']);
    }

    public function testCrosssellSendsNoSkus(): void
    {
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock([
            'type' => 'crosssell',
            'product_skus' => '24-MB01',
        ]));

        $this->assertSame('crosssell', $parameters['type']);
        $this->assertSame('', $parameters['skus']);
    }

    public function testRelatedSliderSendsSkuOfBlockProduct(): void
    {
        $product = new DataObject(['sku' => '24-MB01']);
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock([
            'type' => 'related',
            'product' => $product,
            'product_skus' => '24-MB02',
        ]));

        $this->assertSame('related', $parameters['type']);
        $this->assertSame('24-MB01', $parameters['skus']);
    }

    public function testUpsellSliderWithoutProductSendsNoSkus(): void
    {
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock([
            'type' => 'upsell',
            'product_skus' => '24-MB02',
        ]));

        $this->assertSame('upsell', $parameters['type']);
        $this->assertSame('', $parameters['skus']);
    }

    public function testUnknownTypeFallsBackToSkuSlider(): void
    {
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock([
            'type' => 'bogus',
            'product_skus' => '24-MB02',
        ]));

        $this->assertSame('', $parameters['type']);
        $this->assertSame('24-MB02', $parameters['skus']);
    }

    public function testAllParametersAreSentAsStrings(): void
    {
        $parameters = $this->sliderParameters->getRequestParameters($this->createBlock([
            'category_ids' => '3,4',
            'price_from' => '10',
            'sort_attribute' => 'price',
            'sort_direction' => 'desc',
        ]));

        $this->assertSame('3,4', $parameters['category_ids']);
        $this->assertSame('10', $parameters['price_from']);
        $this->assertSame('', $parameters['price_to']);
        $this->assertSame('price', $parameters['sort_attribute']);
        $this->assertSame('DESC', $parameters['sort_direction']);
        $this->assertContainsOnly('string', $parameters);
    }

    /**
     * @param array<string, string> $parameters
     * @return array<string, mixed>
     */
    private function simulateRequest(array $parameters): array
    {
        parse_str(http_build_query($parameters), $received);
        unset($received[SliderSignature::SIGNATURE_PARAMETER]);

        return $received;
    }

    /**
     * @param array<string, mixed> $data
     * @return Template
     */
    private function createBlock(array $data): Template
    {
        $block = $this->createMock(Template::class);
        $block->method('getData')->willReturnCallback(
            static fn (string $key): mixed => $data[$key] ?? null
        );

        return $block;
    }
}
