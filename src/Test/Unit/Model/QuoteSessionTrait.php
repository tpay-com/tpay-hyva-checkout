<?php

namespace Tpay\Magento\Hyva\Test\Unit\Model;

use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;

trait QuoteSessionTrait
{
    /** @var array<string, mixed> */
    private array $info = [];

    private int $quoteSaves = 0;

    private function createQuote(string $method = 'Tpay_Magento2_Cards'): Quote
    {
        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAdditionalInformation', 'unsAdditionalInformation', 'getAdditionalInformation', 'getMethod'])
            ->getMock();
        $payment->method('setAdditionalInformation')->willReturnCallback(function ($key, $value = null) use ($payment) {
            $this->info[$key] = $value;

            return $payment;
        });
        $payment->method('unsAdditionalInformation')->willReturnCallback(function ($key = null) use ($payment) {
            unset($this->info[$key]);

            return $payment;
        });
        $payment->method('getAdditionalInformation')->willReturnCallback(fn ($key = null) => null === $key ? $this->info : ($this->info[$key] ?? null));
        $payment->method('getMethod')->willReturn($method);

        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()->onlyMethods(['getPayment', 'getId'])->getMock();
        $quote->method('getPayment')->willReturn($payment);
        $quote->method('getId')->willReturn(10);

        return $quote;
    }

    private function createSession(string $method = 'Tpay_Magento2_Cards'): CheckoutSessionFake
    {
        $session = new CheckoutSessionFake();
        $session->fakeQuote = $this->createQuote($method);

        return $session;
    }

    private function createQuoteRepository(): CartRepositoryInterface
    {
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->method('save')->willReturnCallback(function () {
            $this->quoteSaves++;
        });

        return $repository;
    }
}
