<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\Controller;

use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\HyvaWithoutGraphQl\Controller\JsonResultBuilder;

class JsonResultBuilderTest extends TestCase
{
    private Json&MockObject $json;
    private JsonResultBuilder $jsonResultBuilder;

    /** @var array<string, string> */
    private array $headers = [];

    protected function setUp(): void
    {
        $this->headers = [];
        $this->json = $this->createMock(Json::class);
        $this->json->method('setHeader')->willReturnCallback(
            function (string $name, string $value, bool $replace): Json {
                $this->assertTrue($replace);
                $this->headers[$name] = $value;

                return $this->json;
            }
        );

        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($this->json);
        $this->jsonResultBuilder = new JsonResultBuilder($jsonFactory);
    }

    public function testCreateSetsDataStatusAndNoCacheHeaders(): void
    {
        $this->json->expects($this->once())->method('setHttpResponseCode')->with(200);
        $this->json->expects($this->once())->method('setData')->with(['items' => []]);

        $this->assertSame($this->json, $this->jsonResultBuilder->create(['items' => []]));
        $this->assertSame('no-store, no-cache, must-revalidate, max-age=0', $this->headers['Cache-Control']);
        $this->assertSame('no-cache', $this->headers['Pragma']);
    }

    public function testCreateErrorWrapsMessage(): void
    {
        $this->json->expects($this->once())->method('setHttpResponseCode')->with(403);
        $this->json->expects($this->once())->method('setData')
            ->with(['success' => false, 'messages' => ['Nope']]);

        $this->jsonResultBuilder->createError('Nope', 403);
        $this->assertArrayHasKey('Cache-Control', $this->headers);
    }

    public function testCreateErrorDefaultsToBadRequest(): void
    {
        $this->json->expects($this->once())->method('setHttpResponseCode')->with(400);

        $this->jsonResultBuilder->createError('Nope');
    }
}
