<?php

namespace Tpay\Magento\Hyva\Test\Unit\Observer;

use Magento\Checkout\Model\Session;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Payment\Model\MethodInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment as OrderPayment;
use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Model\SelectedPaymentMethod;
use Tpay\Magento\Hyva\Observer\CardDataToOrderPayment;
use Tpay\Magento\Hyva\Observer\ClearCardDataSession;
use Tpay\Magento\Hyva\Test\Unit\Model\QuoteSessionTrait;
use Tpay\Magento\Hyva\Test\Unit\Model\SavedCardsTrait;
use Tpay\Magento2\Service\CardDataStore;
use Tpay\Magento2\Service\TpayService;

class CardDataToOrderPaymentTest extends TestCase
{
    use QuoteSessionTrait;
    use SavedCardsTrait;

    private const CIPHERTEXT = 'UlNBKFBBTnxFWFB8Q1ZDfG9yaWdpbik=';
    private const INCREMENT_ID = '000000042';

    /** @var array<string, mixed> sales_order_payment.additional_information */
    private array $orderInfo = [];

    private ?string $orderPaymentMethod = null;
    private ?int $orderCustomerId = 3;

    /** @var array<string, mixed> checkout session storage of the base module */
    private array $baseSession = [];

    private CardDataStore $baseStore;
    private SelectedPaymentMethod $selectedPaymentMethod;

    protected function setUp(): void
    {
        $this->baseStore = $this->createBaseStore();
        $this->selectedPaymentMethod = new SelectedPaymentMethod();
        $this->saveCard(7, 3);
        $this->saveCard(8, 4);
    }

    /** @dataProvider provideCardsNotOwnedByTheCustomer */
    public function testOrderWithSavedCardNotOwnedByTheCustomerIsNotPlaced(int|string $cardId, ?int $customerId): void
    {
        $session = $this->createSession();
        $this->orderInfo = ['card_id' => $cardId];
        $this->orderCustomerId = $customerId;
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2_Cards');

        try {
            $this->observer(new CardDataSession($session))->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2'));
            self::fail('The order was placed');
        } catch (LocalizedException $exception) {
            self::assertSame('The selected saved card is not available. Choose another card.', $exception->getMessage());
        }
    }

    public static function provideCardsNotOwnedByTheCustomer(): iterable
    {
        yield 'card of another customer' => [8, 3];
        yield 'card of another customer as string' => ['8', 3];
        yield 'card that does not exist' => [99, 3];
        yield 'own card of another customer, guest order' => [7, null];
        yield 'not a card id' => ['7abc', 3];
    }

    public function testCardOfAnotherCustomerDoesNotBlockTransferOrders(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $this->orderInfo = ['group' => 150, 'card_id' => 8];
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2');

        $this->observer(new CardDataSession($session))->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2'));

        self::assertArrayNotHasKey('card_id', $this->orderInfo);
    }

    public function testCardSelectedInCheckoutIsHandedOverThoughTheOrderPaymentIsImportedAsTpay(): void
    {
        $session = $this->createSession();
        $storage = new CardDataSession($session);
        $storage->store(10, self::CIPHERTEXT);
        $this->orderInfo = ['accept_tos' => true, 'card_save' => true, 'card_vendor' => 'visa'];
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2_Cards');

        $this->observer($storage)->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2'));

        self::assertSame(['accept_tos' => true, 'card_save' => true, 'card_vendor' => 'visa', CardDataToOrderPayment::CARD_FLOW_FLAG => true], $this->orderInfo);
        self::assertSame(self::CIPHERTEXT, $this->baseStore->take(self::INCREMENT_ID));
    }

    public function testSavedCardSelectedInCheckoutKeepsTheCardId(): void
    {
        $session = $this->createSession();
        $this->orderInfo = ['card_id' => 7];
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2_Cards');

        $this->observer(new CardDataSession($session))->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2'));

        self::assertSame(['card_id' => 7], $this->orderInfo);
    }

    public function testTransferSelectedInCheckoutDropsCardData(): void
    {
        $session = $this->createSession('Tpay_Magento2');
        $storage = new CardDataSession($session);
        $storage->store(10, self::CIPHERTEXT);
        $this->orderInfo = ['group' => 150, 'card_id' => 7];
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2');

        $this->observer($storage)->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2'));

        self::assertSame(['group' => 150], $this->orderInfo);
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
    }

    public function testNewCardCiphertextIsHandedOverToTheBaseModuleOnly(): void
    {
        $session = $this->createSession();
        $storage = new CardDataSession($session);
        $storage->store(10, self::CIPHERTEXT);
        $this->info['card_data'] = 'LEGACY';
        $this->orderInfo = ['card_data' => 'LEGACY', 'card_save' => true];

        $this->observer($storage)->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2_Cards'));

        self::assertSame(['card_save' => true, 'method_title' => 'Tpay', CardDataToOrderPayment::CARD_FLOW_FLAG => true], $this->orderInfo, 'order payment without the ciphertext');
        self::assertArrayNotHasKey('card_data', $this->info, 'quote must not keep the ciphertext');
        self::assertSame(self::CIPHERTEXT, $this->baseStore->take(self::INCREMENT_ID), 'handed over to the base module');
        self::assertTrue($storage->has(10), 'kept until the order is placed successfully');

        (new ClearCardDataSession($storage))->execute(new Observer());
        self::assertFalse($storage->has(10));
    }

    public function testFlagIsTheOneOfTheBaseModule(): void
    {
        self::assertSame(CardDataStore::CARD_FLOW_FLAG, CardDataToOrderPayment::CARD_FLOW_FLAG);
    }

    public function testCiphertextOfAnotherQuoteIsNotUsed(): void
    {
        $session = $this->createSession();
        $session->values[CardDataSession::SESSION_KEY] = ['quote_id' => '99', 'card_data' => self::CIPHERTEXT];

        $this->observer(new CardDataSession($session))->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2_Cards'));

        self::assertArrayNotHasKey('card_data', $this->orderInfo);
        self::assertArrayNotHasKey(CardDataToOrderPayment::CARD_FLOW_FLAG, $this->orderInfo);
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
    }

    public function testSavedCardIsNotCombinedWithCiphertext(): void
    {
        $session = $this->createSession();
        $storage = new CardDataSession($session);
        $storage->store(10, self::CIPHERTEXT);
        $this->baseStore->put(self::INCREMENT_ID, 'LEGACY');
        $this->orderInfo = ['card_id' => 7, 'card_data' => 'LEGACY', CardDataToOrderPayment::CARD_FLOW_FLAG => true];

        $this->observer($storage)->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2_Cards'));

        self::assertSame(['card_id' => 7, 'method_title' => 'Tpay'], $this->orderInfo);
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
    }

    /** @dataProvider provideTpayNonCardMethods */
    public function testTransferBlikAndGenericOrdersDropCardData(string $method): void
    {
        $session = $this->createSession($method);
        $storage = new CardDataSession($session);
        $storage->store(10, self::CIPHERTEXT);
        $this->baseStore->put(self::INCREMENT_ID, 'LEGACY');
        $this->orderInfo = [
            'group' => 150, 'card_data' => 'X', 'card_id' => 7, 'card_save' => true, 'card_vendor' => 'visa',
            'short_code' => '****4242', CardDataToOrderPayment::CARD_FLOW_FLAG => true,
        ];

        $this->observer($storage)->execute($this->createObserver($session->getQuote(), $method));

        $expected = 'generic-12' === $method ? ['group' => 150, 'channel' => '12', 'method_title' => 'Tpay'] : ['group' => 150];
        self::assertSame($expected, $this->orderInfo);
        self::assertSame('Tpay_Magento2', $this->orderPaymentMethod);
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
    }

    public static function provideTpayNonCardMethods(): iterable
    {
        yield 'transfer / BLIK' => ['Tpay_Magento2'];
        yield 'generic channel' => ['generic-12'];
    }

    public function testOtherPaymentMethodsGetNoTpayData(): void
    {
        $session = $this->createSession('checkmo');
        $this->baseStore->put(self::INCREMENT_ID, 'LEGACY');
        $this->orderInfo = [
            'card_id' => 7, 'card_save' => true, 'card_vendor' => 'visa', 'short_code' => '4242', 'blik_code' => '123456',
            'blik_alias' => 'on', CardDataToOrderPayment::CARD_FLOW_FLAG => true, 'checkmo_note' => 'kept',
            'group' => 150, 'channel' => 12, 'accept_tos' => true,
        ];
        $storage = new CardDataSession($session);
        $storage->store(10, self::CIPHERTEXT);

        $this->observer($storage)->execute($this->createObserver($session->getQuote(), 'checkmo'));

        self::assertSame(['checkmo_note' => 'kept'], $this->orderInfo);
        self::assertSame('checkmo', $this->orderPaymentMethod);
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
        self::assertFalse($storage->has(10));
    }

    public function testCardOrderIsStoredLikeInTheStandardCheckout(): void
    {
        $session = $this->createSession();
        $this->orderInfo = ['card_id' => 7, 'short_code' => '4242'];
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2_Cards');

        $this->observer(new CardDataSession($session))->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2_Cards'));

        self::assertSame('Tpay_Magento2', $this->orderPaymentMethod);
        self::assertSame(['card_id' => 7, 'short_code' => '****4242', 'method_title' => 'Tpay'], $this->orderInfo);
    }

    public function testImportedCardOrderIsNotChangedAgain(): void
    {
        $session = $this->createSession();
        $this->orderInfo = ['card_id' => 7, 'short_code' => '****4242', 'method_title' => 'Karta'];
        $this->selectedPaymentMethod->remember(10, 'Tpay_Magento2_Cards');

        $this->observer(new CardDataSession($session))->execute($this->createObserver($session->getQuote(), 'Tpay_Magento2'));

        self::assertSame('Tpay_Magento2', $this->orderPaymentMethod);
        self::assertSame(['card_id' => 7, 'short_code' => '****4242', 'method_title' => 'Karta'], $this->orderInfo);
    }

    private function observer(CardDataSession $storage): CardDataToOrderPayment
    {
        $method = $this->createMock(MethodInterface::class);
        $method->method('getTitle')->willReturn('Tpay');
        $helper = $this->createMock(PaymentHelper::class);
        $helper->method('getMethodInstance')->with('Tpay_Magento2')->willReturn($method);

        return new CardDataToOrderPayment($storage, $this->baseStore, $this->selectedPaymentMethod, $helper, $this->createSavedCardOwnership());
    }

    private function createBaseStore(): CardDataStore
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->addMethods(['getTpayCardData', 'setTpayCardData'])
            ->getMock();
        $session->method('getTpayCardData')->willReturnCallback(fn () => $this->baseSession[CardDataStore::SESSION_KEY] ?? null);
        $session->method('setTpayCardData')->willReturnCallback(function ($value) use ($session) {
            $this->baseSession[CardDataStore::SESSION_KEY] = $value;

            return $session;
        });

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('encrypt')->willReturnCallback(fn ($value) => '0:3:'.base64_encode(strrev($value)));
        $encryptor->method('decrypt')->willReturnCallback(fn ($value) => strrev(base64_decode(substr($value, 4))));

        return new CardDataStore($session, $encryptor, $this->createMock(TpayService::class));
    }

    private function createObserver(object $quote, string $method): Observer
    {
        $payment = $this->getMockBuilder(OrderPayment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAdditionalInformation', 'unsAdditionalInformation', 'getAdditionalInformation', 'getMethod', 'setMethod'])
            ->getMock();
        $this->orderPaymentMethod = $method;
        $payment->method('setMethod')->willReturnCallback(function ($code) use ($payment) {
            $this->orderPaymentMethod = $code;

            return $payment;
        });
        $payment->method('setAdditionalInformation')->willReturnCallback(function ($key, $value = null) use ($payment) {
            $this->orderInfo[$key] = $value;

            return $payment;
        });
        $payment->method('unsAdditionalInformation')->willReturnCallback(function ($key = null) use ($payment) {
            unset($this->orderInfo[$key]);

            return $payment;
        });
        $payment->method('getAdditionalInformation')->willReturnCallback(fn ($key = null) => null === $key ? $this->orderInfo : ($this->orderInfo[$key] ?? null));
        $payment->method('getMethod')->willReturnCallback(fn () => $this->orderPaymentMethod);

        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()->onlyMethods(['getPayment', 'getIncrementId'])->getMock();
        $order->method('getPayment')->willReturn($payment);
        $order->method('getIncrementId')->willReturn(self::INCREMENT_ID);
        $order->setCustomerId($this->orderCustomerId);

        return new Observer(['event' => new Event(['quote' => $quote, 'order' => $order])]);
    }
}
