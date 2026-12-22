<?php

namespace Tpay\Magento\Hyva\Payment\Method;

use Hyva\Checkout\Model\Magewire\Component\EvaluationInterface;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultInterface;
use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Quote\Api\CartRepositoryInterface;
use Magewirephp\Magewire\Component;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento2\Provider\ConfigurationProvider;

class TpayGeneric extends Component implements EvaluationInterface
{
    public function __construct(
        private readonly SessionCheckout $sessionCheckout,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly ConfigurationProvider $tpayConfigProvider,
        private readonly CardDataSession $cardDataSession,
        // phpcs:ignore
    ) {}

    public function updated($value, $name)
    {
        $quote = $this->sessionCheckout->getQuote();
        if (1 === preg_match('/^generic-([0-9]+)\z/', (string) $quote->getPayment()->getMethod(), $matches)) {
            $quote->getPayment()->setAdditionalInformation('channel', (int) $matches[1]);
        }
        $quote->getPayment()->setAdditionalInformation('group', null);
        $quote->getPayment()->setAdditionalInformation('accept_tos', true);
        $quote->getPayment()->unsAdditionalInformation('card_save');
        $quote->getPayment()->unsAdditionalInformation('card_id');
        $quote->getPayment()->unsAdditionalInformation('card_data');
        $quote->getPayment()->unsAdditionalInformation('card_vendor');
        $quote->getPayment()->unsAdditionalInformation('short_code');
        $quote->getPayment()->setAdditionalInformation('blik_code', '');
        $quote->getPayment()->setAdditionalInformation('blik_alias', '');
        $this->cardDataSession->clear();
        $this->quoteRepository->save($quote);

        return $value;
    }

    public function getTerms()
    {
        return $this->tpayConfigProvider->getTermsURL();
    }

    public function getRegulations()
    {
        return $this->tpayConfigProvider->getRegulationsURL();
    }

    public function evaluateCompletion(EvaluationResultFactory $resultFactory): EvaluationResultInterface
    {
        if (1 !== preg_match('/^generic-[0-9]+\z/', (string) $this->sessionCheckout->getQuote()->getPayment()->getMethod())) {
            return $resultFactory->createSuccess();
        }

        $this->updated(true, 'selected');

        return $resultFactory->createSuccess();
    }
}
