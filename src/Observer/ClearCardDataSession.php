<?php

namespace Tpay\Magento\Hyva\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Tpay\Magento\Hyva\Model\CardDataSession;

class ClearCardDataSession implements ObserverInterface
{
    public function __construct(
        private readonly CardDataSession $cardDataSession,
        // phpcs:ignore
    ) {}

    public function execute(Observer $observer)
    {
        $this->cardDataSession->clear();
    }
}
