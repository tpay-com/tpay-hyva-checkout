<?php

declare(strict_types=1);

namespace Tpay\Magento\Hyva\Test\Unit\Plugin;

use Hyva\Checkout\Magewire\Checkout\Payment\MethodList;
use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use Magewirephp\Magewire\Model\Element\Event;
use Magewirephp\Magewire\Model\Element\FlashMessage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Plugin\KeepTpayPaymentMethodCode;

class KeepTpayPaymentMethodCodeTest extends TestCase
{
    private const QUOTE_ID = 10;

    /** @var null|string method stored on the quote payment */
    private $quoteMethod = 'checkmo';

    /** @var list<string> */
    private $savedMethods = [];

    /** @var array<int, array{0: string, 1: array}> */
    private $emitted = [];

    /** @var list<string> */
    private $errors = [];

    /** @var MockObject&PaymentMethodManagementInterface */
    private $paymentMethodManagement;

    /** @var MockObject&SessionCheckout */
    private $session;

    protected function setUp(): void
    {
        $this->quoteMethod = 'checkmo';
        $this->savedMethods = $this->emitted = $this->errors = [];
    }

    /** @return array<string, array{0: string}> */
    public function tpayAliases(): array
    {
        return ['card' => ['Tpay_Magento2_Cards'], 'generic' => ['generic-12']];
    }

    /** @dataProvider tpayAliases */
    public function testSelectedTpayMethodStaysOnTheQuote(string $code): void
    {
        $plugin = $this->plugin(['checkmo', 'Tpay_Magento2', 'Tpay_Magento2_Cards', 'generic-12']);
        $this->paymentMethodManagement->expects($this->once())->method('set')
            ->willReturnCallback(function ($quoteId, PaymentInterface $payment) use ($code) {
                $this->assertSame(self::QUOTE_ID, $quoteId);
                $this->assertSame($code, $payment->getMethod());
                $this->quoteMethod = 'Tpay_Magento2';

                return 1;
            });
        $this->session->expects($this->once())->method('replaceQuote');

        $result = $plugin->aroundUpdatedMethod($this->component(), $this->failingProceed(), $code);

        $this->assertSame($code, $result);
        $this->assertSame($code, $this->quoteMethod);
        $this->assertSame([$code], $this->savedMethods);
        $this->assertSame([['payment_method_selected', ['method' => $code]]], $this->emitted);
        $this->assertSame([], $this->errors);
    }

    /** @return array<string, array{0: string}> */
    public function unavailableAliases(): array
    {
        return ['cards disabled' => ['Tpay_Magento2_Cards'], 'channel not offered' => ['generic-999']];
    }

    /** @dataProvider unavailableAliases */
    public function testMethodNotAvailableForTheQuoteIsRejected(string $code): void
    {
        $plugin = $this->plugin(['checkmo', 'Tpay_Magento2', 'generic-12']);
        $this->paymentMethodManagement->expects($this->never())->method('set');

        $result = $plugin->aroundUpdatedMethod($this->component('checkmo'), $this->failingProceed(), $code);

        $this->assertSame('checkmo', $result);
        $this->assertSame('checkmo', $this->quoteMethod);
        $this->assertSame([], $this->savedMethods);
        $this->assertSame([], $this->emitted);
        $this->assertCount(1, $this->errors);
    }

    /** @dataProvider unavailableAliases */
    public function testRejectedMethodIsNotShownAsSelected(string $code): void
    {
        $plugin = $this->plugin(['checkmo', 'Tpay_Magento2', 'generic-12']);

        $this->assertSame('checkmo', $plugin->aroundUpdatedMethod($this->component($code), $this->failingProceed(), $code));
        $this->assertCount(1, $this->errors);
    }

    public function testRejectedMethodWithoutPreviousSelectionLeavesNoMethodSelected(): void
    {
        $this->quoteMethod = null;
        $plugin = $this->plugin(['checkmo']);

        $this->assertSame('', $plugin->aroundUpdatedMethod($this->component('generic-999'), $this->failingProceed(), 'generic-999'));
    }

    public function testMethodRejectedByMagentoIsNotKept(): void
    {
        $this->quoteMethod = 'Tpay_Magento2';
        $plugin = $this->plugin(['Tpay_Magento2', 'Tpay_Magento2_Cards']);
        $this->paymentMethodManagement->method('set')->willThrowException(new LocalizedException(__('The requested Payment Method is not available.')));

        $result = $plugin->aroundUpdatedMethod($this->component('Tpay_Magento2'), $this->failingProceed(), 'Tpay_Magento2_Cards');

        $this->assertSame('Tpay_Magento2', $result);
        $this->assertSame([], $this->savedMethods);
        $this->assertSame([], $this->emitted);
        $this->assertCount(1, $this->errors);
    }

    /** @return array<string, array{0: string}> */
    public function otherCodes(): array
    {
        return [
            'base Tpay method' => ['Tpay_Magento2'],
            'other method' => ['checkmo'],
            'not a channel id' => ['generic-12x'],
        ];
    }

    /** @dataProvider otherCodes */
    public function testOtherMethodsAreSavedByHyva(string $code): void
    {
        $plugin = $this->plugin([$code]);
        $this->paymentMethodManagement->expects($this->never())->method('set');

        $result = $plugin->aroundUpdatedMethod($this->component(), function (string $value) {
            return 'hyva:'.$value;
        }, $code);

        $this->assertSame('hyva:'.$code, $result);
    }

    /** @param list<string> $available */
    private function plugin(array $available): KeepTpayPaymentMethodCode
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturnCallback(function () {
            return $this->quoteMethod;
        });
        $payment->method('setMethod')->willReturnCallback(function ($method) use ($payment) {
            $this->quoteMethod = $method;

            return $payment;
        });
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($payment);

        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->method('get')->with(self::QUOTE_ID)->willReturn($quote);
        $repository->method('save')->willReturnCallback(function () {
            $this->savedMethods[] = $this->quoteMethod;
        });

        $this->session = $this->createMock(SessionCheckout::class);
        $this->session->method('getQuoteId')->willReturn((string) self::QUOTE_ID);
        $this->session->method('getQuote')->willReturn($quote);

        $this->paymentMethodManagement = $this->createMock(PaymentMethodManagementInterface::class);
        $this->paymentMethodManagement->method('getList')->with(self::QUOTE_ID)->willReturn(array_map(function (string $code) {
            $method = $this->createMock(MethodInterface::class);
            $method->method('getCode')->willReturn($code);

            return $method;
        }, $available));

        $factory = $this->createMock(PaymentInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(function () {
            $data = [];
            $payment = $this->createMock(PaymentInterface::class);
            $payment->method('setMethod')->willReturnCallback(function ($method) use (&$data, $payment) {
                $data['method'] = $method;

                return $payment;
            });
            $payment->method('getMethod')->willReturnCallback(function () use (&$data) {
                return $data['method'] ?? null;
            });

            return $payment;
        });

        return new KeepTpayPaymentMethodCode($this->session, $repository, $this->paymentMethodManagement, $factory);
    }

    /** @return MethodList&MockObject */
    private function component(?string $method = null): MethodList
    {
        $component = $this->createMock(MethodList::class);
        $component->method = $method;
        $component->method('emit')->willReturnCallback(function (string $event, $params = []) {
            $this->emitted[] = [$event, $params];

            return $this->createMock(Event::class);
        });
        $component->method('dispatchErrorMessage')->willReturnCallback(function ($message) {
            $this->errors[] = (string) $message;

            return $this->createMock(FlashMessage::class);
        });

        return $component;
    }

    private function failingProceed(): callable
    {
        return function (): string {
            $this->fail('Hyvä would import the Tpay method as "Tpay_Magento2"');
        };
    }
}
