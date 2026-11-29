<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Yireo\HyvaWithoutGraphQl\Config\Config;

class ConfigTest extends TestCase
{
    public function testIsEnabledReadsStoreScopedFlag(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('yireo_hyva_without_graph_ql/settings/enabled', ScopeInterface::SCOPE_STORE, 3)
            ->willReturn(true);

        $this->assertTrue((new Config($scopeConfig))->isEnabled(3));
    }

    public function testIsEnabledUsesCurrentStoreByDefault(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('yireo_hyva_without_graph_ql/settings/enabled', ScopeInterface::SCOPE_STORE, null)
            ->willReturn(false);

        $this->assertFalse((new Config($scopeConfig))->isEnabled());
    }
}
