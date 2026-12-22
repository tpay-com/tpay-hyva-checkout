<?php

namespace Tpay\Magento\Hyva\Test\Unit\Magewire\Payment;

use Error;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Api\CartManagementInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use Tpay\Magento\Hyva\Magewire\Payment\PlaceOrderServiceProvider;
use Tpay\Magento\Hyva\Model\SelectedPaymentMethod;
use Tpay\Magento2\Model\TpayPayment;

class PlaceOrderServiceProviderTest extends TestCase
{
    public function testConstructorTypesDoNotDependOnTheHyvaVersion(): void
    {
        foreach ((new ReflectionMethod(PlaceOrderServiceProvider::class, '__construct'))->getParameters() as $parameter) {
            $type = $parameter->getType();
            self::assertInstanceOf(ReflectionNamedType::class, $type);
            self::assertStringStartsNotWith('Hyva\\', $type->getName(), $parameter->getName());
        }
    }

    public function testOrderDataIsNotRequestedWhenHyvaDoesNotHaveIt(): void
    {
        self::assertFalse(class_exists(PlaceOrderServiceProvider::ORDER_DATA_CLASS), 'test environment without AbstractOrderData');
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects(self::never())->method('get');

        $this->create($objectManager);
    }

    /** @runInSeparateProcess */
    public function testOrderDataIsPassedWhenHyvaHasIt(): void
    {
        eval('namespace Hyva\\Checkout\\Model\\Magewire\\Payment; abstract class AbstractOrderData {}'); // phpcs:ignore Magento2.Security.InsecureFunction,Squiz.PHP.Eval.Discouraged
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects(self::once())->method('get')->with(PlaceOrderServiceProvider::ORDER_DATA_CLASS)
            ->willReturn($this->getMockForAbstractClass(PlaceOrderServiceProvider::ORDER_DATA_CLASS));

        $this->create($objectManager);
    }

    /** @runInSeparateProcess */
    public function testMissingOrderDataImplementationIsIgnored(): void
    {
        eval('namespace Hyva\\Checkout\\Model\\Magewire\\Payment; abstract class AbstractOrderData {}'); // phpcs:ignore Magento2.Security.InsecureFunction,Squiz.PHP.Eval.Discouraged
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new Error('Cannot instantiate abstract class'));

        self::assertInstanceOf(PlaceOrderServiceProvider::class, $this->create($objectManager));
    }

    private function create(ObjectManagerInterface $objectManager): PlaceOrderServiceProvider
    {
        return new PlaceOrderServiceProvider(
            $this->createMock(CartManagementInterface::class),
            $this->createMock(TpayPayment::class),
            new SelectedPaymentMethod(),
            $objectManager
        );
    }
}
