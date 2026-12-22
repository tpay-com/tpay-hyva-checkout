<?php

namespace Tpay\Magento\Hyva\Observer;

use Exception;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Payment\Model\InfoInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment as OrderPayment;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Model\SavedCardOwnership;
use Tpay\Magento\Hyva\Model\SelectedPaymentMethod;
use Tpay\Magento2\Api\TpayInterface;
use Tpay\Magento2\Service\CardDataStore;

class CardDataToOrderPayment implements ObserverInterface
{
    public const CARDS_CODE = 'Tpay_Magento2_Cards';
    public const CARD_KEYS = ['card_data', 'card_id', 'card_save', 'card_vendor', 'short_code'];
    public const CARD_FLOW_FLAG = 'card_payment';
    public const TPAY_ONLY_KEYS = [...self::CARD_KEYS, self::CARD_FLOW_FLAG, 'blik_code', 'blik_alias', 'group', 'channel', 'accept_tos'];
    private const TITLE_KEY = 'method_title';

    public function __construct(
        private readonly CardDataSession $cardDataSession,
        private readonly CardDataStore $cardDataStore,
        private readonly SelectedPaymentMethod $selectedPaymentMethod,
        private readonly PaymentHelper $paymentHelper,
        private readonly SavedCardOwnership $savedCardOwnership,
        // phpcs:ignore
    ) {}

    public function execute(Observer $observer)
    {
        $event = $observer->getEvent();
        $quote = $event->getData('quote');
        $order = $event->getData('order');
        if (!$quote instanceof Quote || !$order instanceof Order || !$order->getPayment() instanceof InfoInterface) {
            return;
        }

        $quote->getPayment()->unsAdditionalInformation('card_data');

        $payment = $order->getPayment();
        $method = $this->selectedPaymentMethod->get($quote->getId()) ?? (string) $payment->getMethod();
        $incrementId = (string) $order->getIncrementId();

        if (self::CARDS_CODE !== $method) {
            if ($this->isTpayNonCardMethod($method)) {
                foreach ([...self::CARD_KEYS, self::CARD_FLOW_FLAG] as $key) {
                    $payment->unsAdditionalInformation($key);
                }
                $this->dropHandedOver($incrementId);
                $this->normalizeMethod($payment);
            } else {
                foreach (self::TPAY_ONLY_KEYS as $key) {
                    $payment->unsAdditionalInformation($key);
                }
                $this->dropHandedOver($incrementId);
                $this->cardDataSession->clear();
            }

            return;
        }

        $payment->unsAdditionalInformation('card_data');

        $cardId = $payment->getAdditionalInformation('card_id');
        if (!empty($cardId) && !$this->savedCardOwnership->isOwnedBy($cardId, $order->getCustomerId())) {
            throw new LocalizedException(__('The selected saved card is not available. Choose another card.'));
        }

        $this->normalizeMethod($payment);
        $this->normalizeShortCode($payment);

        if (!empty($cardId)) {
            $payment->unsAdditionalInformation(self::CARD_FLOW_FLAG);
            $this->dropHandedOver($incrementId);

            return;
        }

        $cardData = $this->cardDataSession->get($quote->getId());
        if (null === $cardData) {
            return;
        }

        $this->cardDataStore->put($incrementId, $cardData);
        $payment->setAdditionalInformation(self::CARD_FLOW_FLAG, true);
    }

    private function normalizeMethod(InfoInterface $payment): void
    {
        if (!$payment instanceof OrderPayment) {
            return;
        }

        $code = (string) $payment->getMethod();
        if (!$this->isTpayMethodAlias($code)) {
            return;
        }

        if (1 === preg_match('/^generic-([0-9]+)\z/', $code, $matches)) {
            $payment->setAdditionalInformation(TpayInterface::CHANNEL, $matches[1]);
        }

        $payment->setMethod(TpayInterface::CODE);
        $payment->unsetData('method_instance');

        if (empty($payment->getAdditionalInformation(self::TITLE_KEY))) {
            try {
                $payment->setAdditionalInformation(self::TITLE_KEY, $this->paymentHelper->getMethodInstance(TpayInterface::CODE)->getTitle());
            } catch (Exception $exception) {
            }
        }
    }

    private function normalizeShortCode(InfoInterface $payment): void
    {
        $shortCode = $payment->getAdditionalInformation(TpayInterface::SHORT_CODE);

        if (is_string($shortCode) && 1 === preg_match('/^[0-9]{4}\z/', $shortCode)) {
            $payment->setAdditionalInformation(TpayInterface::SHORT_CODE, '****'.$shortCode);
        }
    }

    private function isTpayMethodAlias(string $code): bool
    {
        return self::CARDS_CODE === $code || 1 === preg_match('/^generic-[0-9]+\z/', $code);
    }

    private function dropHandedOver(string $incrementId): void
    {
        if ('' !== $incrementId) {
            $this->cardDataStore->take($incrementId);
        }
    }

    private function isTpayNonCardMethod(string $method): bool
    {
        if ('Tpay_Magento2' === $method) {
            return true;
        }

        return 1 === preg_match('/^generic-[0-9]+\z/', $method);
    }
}
