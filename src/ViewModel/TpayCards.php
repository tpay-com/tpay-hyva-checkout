<?php

namespace Tpay\Magento\Hyva\ViewModel;

use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Tpay\Magento2\Provider\ConfigurationProvider;

class TpayCards implements ArgumentInterface
{
    public function __construct(
        private readonly SessionCheckout $sessionCheckout,
        private readonly ConfigurationProvider $tpayConfigProvider,
        // phpcs:ignore
    ) {}

    public function canSaveCC(): bool
    {
        return !empty($this->sessionCheckout->getQuote()->getCustomerId())
            && $this->tpayConfigProvider->getCardSaveEnabled();
    }

    public function getPublicKey(): string
    {
        $key = preg_replace('/\s+/', '', (string) $this->tpayConfigProvider->getRSAKey());

        if (
            !is_string($key)
            || '' === $key
            || 1 !== preg_match('/^[A-Za-z0-9+\/]+={0,2}\z/', $key)
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- the RSA key is Base64 by definition
            || false === base64_decode($key, true)
        ) {
            return '';
        }

        return $key;
    }
}
