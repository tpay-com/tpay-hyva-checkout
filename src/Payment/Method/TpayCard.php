<?php

namespace Tpay\Magento\Hyva\Payment\Method;

use Exception;
use Hyva\Checkout\Model\Magewire\Component\EvaluationInterface;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultInterface;
use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Quote\Api\CartRepositoryInterface;
use Magewirephp\Magewire\Component;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Model\SavedCardOwnership;
use Tpay\Magento2\Model\ApiFacade\TpayConfig\CardConfigFacade;
use Tpay\Magento2\Provider\ConfigurationProvider;

class TpayCard extends Component implements EvaluationInterface
{
    public const SUPPORTED_VENDORS = ['visa', 'jcb', 'dinersclub', 'maestro', 'amex', 'mastercard'];
    public const TRANSFER_KEYS = ['group' => null, 'blik_code' => '', 'blik_alias' => ''];

    public int|string $saved = '';
    public bool $hasToken = false;
    public string $suffix = '';
    public string $type = '';
    public bool $save = false;

    public function __construct(
        private readonly SessionCheckout $sessionCheckout,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly ConfigurationProvider $tpayConfigProvider,
        private readonly CardConfigFacade $cardConfigFacade,
        private readonly CardDataSession $cardDataSession,
        private readonly SavedCardOwnership $savedCardOwnership,
        // phpcs:ignore
    ) {}

    public function mount(): void
    {
        $quote = $this->sessionCheckout->getQuote();
        $data = (array) $quote->getPayment()->getAdditionalInformation();
        $cardId = $data['card_id'] ?? null;
        $this->saved = $this->isOwnedCard($cardId) ? (int) $cardId : 'new_card';
        $this->hasToken = $this->cardDataSession->has($quote->getId());
    }

    public function updated($value, $name)
    {
        $this->sanitizeCardMetadata();
        $this->sanitizeSavedCard();

        $quote = $this->sessionCheckout->getQuote();
        $this->hasToken = $this->cardDataSession->has($quote->getId());
        $quote->getPayment()->setAdditionalInformation('accept_tos', true);
        $quote->getPayment()->unsAdditionalInformation('card_data');
        $quote->getPayment()->setAdditionalInformation('card_id', 'new_card' == $this->saved ? null : $this->saved);
        foreach (self::TRANSFER_KEYS as $key => $emptyValue) {
            $quote->getPayment()->setAdditionalInformation($key, $emptyValue);
        }
        $quote->getPayment()->setAdditionalInformation('channel', null);
        if ($this->save && 'new_card' == $this->saved) {
            $quote->getPayment()->setAdditionalInformation('card_save', true);
            $quote->getPayment()->setAdditionalInformation('short_code', '' !== $this->suffix ? $this->suffix : false);
            $quote->getPayment()->setAdditionalInformation('card_vendor', $this->getVendorFromType($this->type) ?? 'undefined');
        } else {
            $quote->getPayment()->unsAdditionalInformation('card_save');
        }
        $this->quoteRepository->save($quote);

        return $value;
    }

    public function canSaveCC(): bool
    {
        return !empty($this->sessionCheckout->getQuote()->getCustomerId())
            && $this->tpayConfigProvider->getCardSaveEnabled();
    }

    public function getTerms(): string
    {
        return $this->tpayConfigProvider->getTermsURL();
    }

    public function getRegulations()
    {
        return $this->tpayConfigProvider->getRegulationsURL();
    }

    public function preserveToken(string $token, string $type, string $suffix, bool $save): void
    {
        $this->cardDataSession->store($this->sessionCheckout->getQuote()->getId(), $token);
        $this->type = $type;
        $this->suffix = $suffix;
        $this->save = $save;
        $this->updated($save, 'save');
    }

    public function clearToken(): void
    {
        $this->cardDataSession->clear();
        $this->hasToken = false;
    }

    public function getTokens(): array
    {
        try {
            $config = $this->cardConfigFacade->getConfig();

            return $config['tpaycards']['payment']['customerTokens'] ?? [];
        } catch (Exception $e) {
            return [];
        }
    }

    public function evaluateCompletion(EvaluationResultFactory $resultFactory): EvaluationResultInterface
    {
        if ('Tpay_Magento2_Cards' != $this->sessionCheckout->getQuote()->getPayment()->getMethod()) {
            return $resultFactory->createSuccess();
        }

        $cardId = $this->sessionCheckout->getQuote()->getPayment()->getAdditionalInformation('card_id');
        if (('new_card' != $this->saved || !empty($cardId)) && !$this->isOwnedCard('new_card' == $this->saved ? $cardId : $this->saved)) {
            return $resultFactory->createErrorMessageEvent(__('The selected saved card is not available. Choose another card.'))
                ->withCustomEvent('payment:method:error');
        }

        if ('new_card' == $this->saved && !$this->cardDataSession->has($this->sessionCheckout->getQuote()->getId())) {
            $errorMessageEvent = $resultFactory->createErrorMessageEvent(__('No card data'))
                ->withCustomEvent('payment:method:error');

            return $resultFactory->createValidation('validateTpayCardData')->withFailureResult($errorMessageEvent);
        }

        $quote = $this->sessionCheckout->getQuote();
        if (!$quote->getPayment()->getAdditionalInformation('accept_tos')) {
            $quote->getPayment()->setAdditionalInformation('accept_tos', true);
            $this->quoteRepository->save($quote);
        }

        return $resultFactory->createSuccess();
    }

    private function sanitizeSavedCard(): void
    {
        if ('new_card' !== $this->saved) {
            $this->saved = $this->isOwnedCard($this->saved) ? (int) $this->saved : 'new_card';
        }
    }

    private function isOwnedCard(mixed $cardId): bool
    {
        return $this->savedCardOwnership->isOwnedBy($cardId, $this->sessionCheckout->getQuote()->getCustomerId());
    }

    private function sanitizeCardMetadata(): void
    {
        if (1 !== preg_match('/^\d{4}\z/', $this->suffix)) {
            $this->suffix = '';
        }

        if (null === $this->getVendorFromType($this->type)) {
            $this->type = '';
        }
    }

    private function getVendorFromType(string $type): ?string
    {
        if (1 !== preg_match('/^tpay-([a-z]+)-icon\z/', $type, $matches)) {
            return null;
        }

        return in_array($matches[1], self::SUPPORTED_VENDORS, true) ? $matches[1] : null;
    }
}
