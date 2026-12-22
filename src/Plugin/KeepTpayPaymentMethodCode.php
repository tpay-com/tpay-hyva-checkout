<?php

declare(strict_types=1);

namespace Tpay\Magento\Hyva\Plugin;

use Hyva\Checkout\Magewire\Checkout\Payment\MethodList;
use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Throwable;
use Tpay\Magento2\Api\TpayInterface;

class KeepTpayPaymentMethodCode
{
    public const CARDS_CODE = 'Tpay_Magento2_Cards';

    public function __construct(
        private readonly SessionCheckout $sessionCheckout,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly PaymentMethodManagementInterface $paymentMethodManagement,
        private readonly PaymentInterfaceFactory $paymentFactory
        // phpcs:ignore
    ) {}

    public function aroundUpdatedMethod(MethodList $subject, callable $proceed, string $value): string
    {
        if (!self::isTpayMethodAlias($value)) {
            return $proceed($value);
        }

        $previousMethod = $this->getQuoteMethod();

        try {
            $quoteId = (int) $this->sessionCheckout->getQuoteId();

            if (!$this->isAvailable($quoteId, $value)) {
                throw new LocalizedException(__('The requested Payment Method is not available.'));
            }

            $payment = $this->paymentFactory->create();
            $payment->setMethod($value);
            $this->paymentMethodManagement->set($quoteId, $payment);

            $quote = $this->cartRepository->get($quoteId);

            if (TpayInterface::CODE !== $quote->getPayment()->getMethod()) {
                throw new LocalizedException(__('The requested Payment Method is not available.'));
            }

            $quote->getPayment()->setMethod($value);
            $this->cartRepository->save($quote);
            $this->sessionCheckout->replaceQuote($quote);

            $subject->emit('payment_method_selected', ['method' => $value]);

            return $value;
        } catch (LocalizedException $exception) {
            $subject->dispatchErrorMessage((string) __('Something went wrong while saving your payment preferences.'));
        }

        return $previousMethod;
    }

    public static function isTpayMethodAlias(string $code): bool
    {
        return self::CARDS_CODE === $code || 1 === preg_match('/^generic-[0-9]+\z/', $code);
    }

    private function getQuoteMethod(): string
    {
        try {
            return (string) $this->sessionCheckout->getQuote()->getPayment()->getMethod();
        } catch (Throwable $exception) {
            return '';
        }
    }

    private function isAvailable(int $quoteId, string $code): bool
    {
        foreach ($this->paymentMethodManagement->getList($quoteId) as $method) {
            if ($method instanceof MethodInterface && $method->getCode() === $code) {
                return true;
            }
        }

        return false;
    }
}
