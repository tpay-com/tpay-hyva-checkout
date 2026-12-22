<?php

namespace Tpay\Magento\Hyva\Payment\Method;

use Hyva\Checkout\Model\Magewire\Component\EvaluationInterface;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultInterface;
use Magento\Checkout\Model\Session as SessionCheckout;
use Magento\Quote\Api\CartRepositoryInterface;
use Magewirephp\Magewire\Component;
use Psr\Log\LoggerInterface;
use Throwable;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Observer\CardDataToOrderPayment;
use Tpay\Magento2\Model\AliasRepository;
use Tpay\Magento2\Model\ApiFacade\TpayConfig\ConfigFacade;
use Tpay\Magento2\Provider\ConfigurationProvider;
use Tpay\Magento2\Service\TpayAliasServiceInterface;

class Tpay extends Component implements EvaluationInterface
{
    public int $group = 0;
    public string $blikCode = '';
    public bool $blikAlias = false;
    private array $config = [];
    private bool $configLoaded = false;

    public function __construct(
        private readonly SessionCheckout $sessionCheckout,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly ConfigurationProvider $tpayConfigProvider,
        private readonly ConfigFacade $configFacade,
        private readonly AliasRepository $aliasRepository,
        private readonly CardDataSession $cardDataSession,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?TpayAliasServiceInterface $aliasService = null,
        // phpcs:ignore
    ) {}

    public function mount(): void
    {
        $data = (array) $this->sessionCheckout->getQuote()->getPayment()->getAdditionalInformation();
        $this->group = (int) ($data['group'] ?? 0);
        $this->blikCode = is_scalar($data['blik_code'] ?? null) ? (string) $data['blik_code'] : '';
        $this->blikAlias = 'on' === ($data['blik_alias'] ?? '') && $this->canUseBlikAlias();
    }

    public function updated($value, $name)
    {
        $quote = $this->sessionCheckout->getQuote();
        if ($this->blikAlias && !$this->canUseBlikAlias()) {
            $this->blikAlias = false;
        }
        if ('blikAlias' === $name && $this->blikAlias) {
            $this->blikCode = '';
            $this->group = 0;
        } elseif ('blikCode' === $name && '' !== $this->blikCode) {
            $this->group = 0;
        }

        $quote->getPayment()->setAdditionalInformation('group', $this->group);
        $quote->getPayment()->setAdditionalInformation('blik_code', $this->blikCode);
        $quote->getPayment()->setAdditionalInformation('blik_alias', $this->blikAlias ? 'on' : '');
        $quote->getPayment()->setAdditionalInformation('accept_tos', true);
        $quote->getPayment()->setAdditionalInformation('channel', null);
        foreach (CardDataToOrderPayment::CARD_KEYS as $key) {
            $quote->getPayment()->unsAdditionalInformation($key);
        }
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

    public function selectGroup(int $group)
    {
        $this->group = $group;
        if ($group > 0) {
            $this->blikCode = '';
            $this->blikAlias = false;
        }
        $this->updated($group, 'group');
    }

    public function getUseBlik()
    {
        return $this->getConfig()['tpay']['payment']['blikStatus'] ?? false;
    }

    public function getGroups()
    {
        return $this->getConfig()['tpay']['payment']['groups'] ?? [];
    }

    public function evaluateCompletion(EvaluationResultFactory $resultFactory): EvaluationResultInterface
    {
        $quote = $this->sessionCheckout->getQuote();
        if ('Tpay_Magento2' != $quote->getPayment()->getMethod()) {
            return $resultFactory->createSuccess();
        }

        $hasValidAlias = $this->blikAlias && $this->canUseBlikAlias();
        if ($this->blikAlias && !$hasValidAlias) {
            $this->blikAlias = false;
        }

        if (!$hasValidAlias && '' !== $this->blikCode && 1 !== preg_match('/^\d{6}\z/', $this->blikCode)) {
            $errorMessageEvent = $resultFactory->createErrorMessageEvent(__('Invalid BLIK code'))
                ->withCustomEvent('payment:method:error');

            return $resultFactory->createValidation('validateTpayBlikCode')->withFailureResult($errorMessageEvent);
        }

        if ('' === $this->blikCode && !$hasValidAlias && $this->group < 1) {
            $errorMessageEvent = $resultFactory->createErrorMessageEvent(__('Payment method not selected'))
                ->withCustomEvent('payment:method:error');

            return $resultFactory->createValidation('validateTpayMethodSelection')->withFailureResult($errorMessageEvent);
        }

        if (!$quote->getPayment()->getAdditionalInformation('accept_tos')) {
            $quote->getPayment()->setAdditionalInformation('accept_tos', true);
            $this->quoteRepository->save($quote);
        }

        return $resultFactory->createSuccess();
    }

    public function canUseBlikAlias(): bool
    {
        $quote = $this->sessionCheckout->getQuote();
        $customerId = (int) $quote->getCustomerId();
        if ($customerId <= 0) {
            return false;
        }

        try {
            if (null !== $this->aliasService) {
                $storeId = null !== $quote->getStoreId() ? (int) $quote->getStoreId() : null;

                return !empty($this->aliasService->getCustomerAlias($customerId, $storeId));
            }

            $alias = $this->aliasRepository->findByCustomerId($customerId);

            return null !== $alias && (int) $alias->getData('cli_id') === $customerId;
        } catch (Throwable $exception) {
            $this->logger?->warning('Unable to verify Tpay BLIK alias availability: '.$exception->getMessage());

            return false;
        }
    }

    private function getConfig(): array
    {
        if ($this->configLoaded) {
            return $this->config;
        }

        $this->configLoaded = true;
        try {
            $this->config = $this->configFacade->getConfig();
        } catch (Throwable $exception) {
            $this->logger?->warning('Unable to load Tpay checkout configuration: '.$exception->getMessage());
            $this->config = [];
        }

        return $this->config;
    }
}
