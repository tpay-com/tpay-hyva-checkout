<?php

declare(strict_types=1);

namespace Tpay\Magento\Hyva\Model;

class SelectedPaymentMethod
{
    /** @var array<string, string> quote id => method code */
    private array $methods = [];

    public function remember(null|int|string $quoteId, string $method): void
    {
        if (null !== $quoteId && '' !== (string) $quoteId && '' !== $method) {
            $this->methods[(string) $quoteId] = $method;
        }
    }

    public function get(null|int|string $quoteId): ?string
    {
        return null === $quoteId ? null : ($this->methods[(string) $quoteId] ?? null);
    }

    public function forget(null|int|string $quoteId): void
    {
        if (null !== $quoteId) {
            unset($this->methods[(string) $quoteId]);
        }
    }
}
