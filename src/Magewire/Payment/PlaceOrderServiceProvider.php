<?php

namespace Tpay\Magento\Hyva\Magewire\Payment;

use Hyva\Checkout\Model\Magewire\Payment\AbstractPlaceOrderService;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Model\Quote;
use Throwable;
use Tpay\Magento\Hyva\Model\SelectedPaymentMethod;
use Tpay\Magento2\Model\TpayPayment;

class PlaceOrderServiceProvider extends AbstractPlaceOrderService
{
    public const ORDER_DATA_CLASS = 'Hyva\\Checkout\\Model\\Magewire\\Payment\\AbstractOrderData';

    public function __construct(
        CartManagementInterface $cartManagement,
        private readonly TpayPayment $tpay,
        private readonly SelectedPaymentMethod $selectedPaymentMethod,
        ObjectManagerInterface $objectManager,
    ) {
        parent::__construct($cartManagement, ...self::getOrderDataArguments($objectManager));
    }

    public function placeOrder(Quote $quote): int
    {
        $this->selectedPaymentMethod->remember($quote->getId(), (string) $quote->getPayment()->getMethod());

        try {
            return parent::placeOrder($quote);
        } finally {
            $this->selectedPaymentMethod->forget($quote->getId());
        }
    }

    public function getRedirectUrl(Quote $quote, ?int $orderId = null): string
    {
        return $this->tpay->getPaymentRedirectUrl();
    }

    /** @return list<object> */
    private static function getOrderDataArguments(ObjectManagerInterface $objectManager): array
    {
        if (!class_exists(self::ORDER_DATA_CLASS)) {
            return [];
        }

        try {
            return [$objectManager->get(self::ORDER_DATA_CLASS)];
        } catch (Throwable $exception) {
            return [];
        }
    }
}
