<?php

namespace Tpay\Magento\Hyva\Test\Unit\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Layout;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Observer\LayoutGenerateBlockAfter;

class LayoutGenerateBlockAfterTest extends TestCase
{
    public function testGenericMethodsOfTheStoreViewAreAdded(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('getValue')
            ->with('payment/tpaycom_magento2basic/openapi_settings/onsite_channels', ScopeInterface::SCOPE_STORE)
            ->willReturn('12,34');

        $parent = new class () {
            public array $added = [];

            public function getChildBlock(string $alias)
            {
                return false;
            }

            public function addChild(string $alias, string $block, array $data = [])
            {
                $this->added[] = $alias;

                return $this;
            }
        };

        (new LayoutGenerateBlockAfter($config))->execute($this->createObserver($parent));

        self::assertSame(['generic-12', 'generic-34'], $parent->added);
    }

    public function testGenericBlockWithoutParentIsIgnored(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('12');

        (new LayoutGenerateBlockAfter($config))->execute($this->createObserver(false));

        $this->addToAssertionCount(1);
    }

    /** @param false|object $parent */
    private function createObserver($parent): Observer
    {
        $block = new class ($parent) {
            public function __construct(
                private $parent
                // phpcs:ignore Squiz.WhiteSpace.ScopeClosingBrace.ContentBefore
            ) {}

            public function getData(): array
            {
                return [];
            }

            public function getTemplate(): string
            {
                return 'Tpay_HyvaCheckout::component/payment/method/tpay_generic.phtml';
            }

            public function getParentBlock()
            {
                return $this->parent;
            }
        };

        $layout = $this->createMock(Layout::class);
        $layout->method('getBlock')->with('checkout.payment.method.generic')->willReturn($block);

        return new Observer(['event' => new Event(['layout' => $layout])]);
    }
}
