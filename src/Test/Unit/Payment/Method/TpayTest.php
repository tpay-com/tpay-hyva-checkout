<?php

namespace Tpay\Magento\Hyva\Test\Unit\Payment\Method;

use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Payment\Method\Tpay;
use Tpay\Magento\Hyva\Payment\Method\TpayCard;
use Tpay\Magento\Hyva\Payment\Method\TpayGeneric;
use Tpay\Magento\Hyva\Test\Unit\Model\CheckoutSessionFake;
use Tpay\Magento\Hyva\Test\Unit\Model\QuoteSessionTrait;
use Tpay\Magento\Hyva\Test\Unit\Model\SavedCardsTrait;
use Tpay\Magento2\Model\Alias;
use Tpay\Magento2\Model\AliasRepository;
use Tpay\Magento2\Model\ApiFacade\TpayConfig\CardConfigFacade;
use Tpay\Magento2\Model\ApiFacade\TpayConfig\ConfigFacade;
use Tpay\Magento2\Provider\ConfigurationProvider;
use Tpay\Magento2\Validator\AdditionalPaymentInfoValidator;

class TpayTest extends TestCase
{
    use QuoteSessionTrait;
    use SavedCardsTrait;

    private const CIPHERTEXT = 'UlNBKFBBTnxFWFB8Q1ZDfG9yaWdpbik=';

    public function testSelectingABankGroupClearsANewCard(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $this->createCard($session)->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', true);
        $this->info['card_data'] = self::CIPHERTEXT;

        $this->createTpay($session)->selectGroup(150);

        self::assertSame(150, $this->info['group']);
        foreach (['card_data', 'card_id', 'card_save', 'card_vendor', 'short_code'] as $key) {
            self::assertArrayNotHasKey($key, $this->info, $key);
        }
        self::assertFalse((new CardDataSession($session))->has(10));
        self::assertFalse((new AdditionalPaymentInfoValidator())->validateCardData($this->info), 'base module would route to card payment');
    }

    public function testBlikCodeClearsASavedCard(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $session->getQuote()->setCustomerId(3);
        $this->saveCard(7, 3);
        $card = $this->createCard($session);
        $card->saved = 7;
        $card->updated(7, 'saved');
        self::assertSame(7, $this->info['card_id']);

        $tpay = $this->createTpay($session);
        $tpay->blikCode = '123456';
        $tpay->updated('123456', 'blikCode');

        self::assertArrayNotHasKey('card_id', $this->info);
        self::assertSame('123456', $this->info['blik_code']);
        self::assertFalse((new AdditionalPaymentInfoValidator())->validateCardData($this->info));
    }

    public function testGenericMethodClearsTheSessionCiphertext(): void
    {
        $session = $this->createSession('generic-12');
        $this->createCard($session)->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        $generic = new TpayGeneric($session, $this->createQuoteRepository(), $this->createMock(ConfigurationProvider::class), new CardDataSession($session));
        $generic->updated('selected', true);

        self::assertFalse((new CardDataSession($session))->has(10));
        self::assertArrayNotHasKey('card_data', $this->info);
    }

    public function testTransferFormMountsAfterTheCardForm(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $this->createCard($session)->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        $tpay = $this->createTpay($session);
        $tpay->mount();

        self::assertSame(0, $tpay->group);
        self::assertSame('', $tpay->blikCode);
        self::assertFalse($tpay->blikAlias);
    }

    public function testTransferFormMountsWithoutTransferKeys(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $this->info = [];

        $tpay = $this->createTpay($session, 5);
        $tpay->mount();

        self::assertSame('', $tpay->blikCode);
        self::assertFalse($tpay->blikAlias);

        $this->info = ['blik_code' => null, 'blik_alias' => 'on', 'group' => '150'];
        $tpay->mount();

        self::assertSame('', $tpay->blikCode);
        self::assertTrue($tpay->blikAlias);
        self::assertSame(150, $tpay->group);
    }

    public function testTransferClearsTheChannelOfAGenericMethod(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $this->info = ['channel' => '12'];

        $this->createTpay($session)->selectGroup(150);

        self::assertNull($this->info['channel']);
    }

    public function testGenericMethodEmptiesBlikKeys(): void
    {
        $session = $this->createSession('generic-12');
        $this->info = ['blik_code' => '123456', 'blik_alias' => 'on'];

        (new TpayGeneric($session, $this->createQuoteRepository(), $this->createMock(ConfigurationProvider::class), new CardDataSession($session)))->updated('selected', true);

        self::assertSame('', $this->info['blik_code']);
        self::assertSame('', $this->info['blik_alias']);
    }

    public function testSavedBlikAliasIsEnoughToPlaceTheOrder(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $tpay = $this->createTpay($session, 5);
        $tpay->blikAlias = true;

        self::assertSame('success', $this->evaluate($tpay));

        $tpay->blikAlias = false;
        self::assertSame('error', $this->evaluate($tpay));
    }

    public function testBlikAliasOfACustomerWithoutAliasIsIgnored(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $this->info = ['blik_alias' => 'on'];

        $tpay = $this->createTpay($session);
        $tpay->mount();
        self::assertFalse($tpay->blikAlias);

        $tpay->blikAlias = true;
        self::assertSame('error', $this->evaluate($tpay));
    }

    public function testSelectingABankGroupClearsBlik(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $tpay = $this->createTpay($session, 5);
        $tpay->blikCode = '123456';
        $tpay->blikAlias = true;

        $tpay->selectGroup(150);

        self::assertSame(150, $this->info['group']);
        self::assertSame('', $this->info['blik_code']);
        self::assertSame('', $this->info['blik_alias']);
    }

    public function testTermsDoNotNeedACheckbox(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $tpay = $this->createTpay($session);
        $tpay->group = 150;

        self::assertSame('success', $this->evaluate($tpay));
        self::assertTrue($this->info['accept_tos']);

        $this->info['accept_tos'] = false;
        $tpay->updated(150, 'group');
        self::assertTrue($this->info['accept_tos']);
    }

    private function evaluate(Tpay $tpay): string
    {
        $factory = $this->createMock(EvaluationResultFactory::class);
        $factory->method('createSuccess')->willThrowException(new RuntimeException('success'));
        $factory->method('createErrorMessageEvent')->willThrowException(new RuntimeException('error'));

        try {
            $tpay->evaluateCompletion($factory);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return 'none';
    }

    private function createCard(CheckoutSessionFake $session): TpayCard
    {
        $card = new TpayCard(
            $session,
            $this->createQuoteRepository(),
            $this->createMock(ConfigurationProvider::class),
            $this->createMock(CardConfigFacade::class),
            new CardDataSession($session),
            $this->createSavedCardOwnership()
        );
        $card->saved = 'new_card';

        return $card;
    }

    private function createTpay(CheckoutSessionFake $session, ?int $customerWithAlias = null): Tpay
    {
        $config = $this->createMock(ConfigFacade::class);
        $config->method('getConfig')->willReturn([]);

        $aliases = $this->createMock(AliasRepository::class);
        if (null !== $customerWithAlias) {
            $session->getQuote()->setCustomerId($customerWithAlias);
            $alias = $this->getMockBuilder(Alias::class)->disableOriginalConstructor()->onlyMethods(['getData'])->getMock();
            $alias->method('getData')->willReturnCallback(fn ($key = '') => 'cli_id' === $key ? $customerWithAlias : null);
            $aliases->method('findByCustomerId')->willReturn($alias);
        }

        return new Tpay(
            $session,
            $this->createQuoteRepository(),
            $this->createMock(ConfigurationProvider::class),
            $config,
            $aliases,
            new CardDataSession($session)
        );
    }
}
