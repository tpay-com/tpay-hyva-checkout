<?php

namespace Tpay\Magento\Hyva\Model;

use Magento\Checkout\Model\Session as SessionCheckout;

class CardDataSession
{
    public const SESSION_KEY = 'tpay_hyva_card_data';
    public const MAX_LENGTH = 2048;

    public function __construct(
        private readonly SessionCheckout $sessionCheckout,
        // phpcs:ignore
    ) {}

    public function store(null|int|string $quoteId, string $cardData): bool
    {
        if (!$this->isValidQuoteId($quoteId) || !$this->isValidCardData($cardData)) {
            $this->clear();

            return false;
        }

        $this->sessionCheckout->setData(self::SESSION_KEY, ['quote_id' => (string) $quoteId, 'card_data' => $cardData]);

        return true;
    }

    public function get(null|int|string $quoteId): ?string
    {
        $data = $this->sessionCheckout->getData(self::SESSION_KEY);

        if (
            !$this->isValidQuoteId($quoteId)
            || !is_array($data)
            || !isset($data['quote_id'], $data['card_data'])
            || (string) $quoteId !== $data['quote_id']
            || !is_string($data['card_data'])
            || !$this->isValidCardData($data['card_data'])
        ) {
            return null;
        }

        return $data['card_data'];
    }

    public function has(null|int|string $quoteId): bool
    {
        return null !== $this->get($quoteId);
    }

    public function clear(): void
    {
        $this->sessionCheckout->unsetData(self::SESSION_KEY);
    }

    public function isValidCardData(string $cardData): bool
    {
        return '' !== $cardData
            && strlen($cardData) <= self::MAX_LENGTH
            && 1 === preg_match('/^[A-Za-z0-9+\/]+={0,2}\z/', $cardData);
    }

    private function isValidQuoteId(null|int|string $quoteId): bool
    {
        return null !== $quoteId && '' !== (string) $quoteId && '0' !== (string) $quoteId;
    }
}
