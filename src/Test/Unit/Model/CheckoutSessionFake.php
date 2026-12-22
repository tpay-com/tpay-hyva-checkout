<?php

namespace Tpay\Magento\Hyva\Test\Unit\Model;

use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Quote\Model\Quote;

class CheckoutSessionFake extends SessionCheckout
{
    /** @var array<string, mixed> */
    public array $values = [];

    public ?Quote $fakeQuote = null;

    // phpcs:ignore
    public function __construct() {}

    public function getQuote()
    {
        return $this->fakeQuote;
    }

    public function getData($key = '', $clear = false)
    {
        $value = $this->values[$key] ?? null;
        if ($clear) {
            unset($this->values[$key]);
        }

        return $value;
    }

    public function setData(string $key, $value): self
    {
        $this->values[$key] = $value;

        return $this;
    }

    public function unsetData(string $key): self
    {
        unset($this->values[$key]);

        return $this;
    }
}
