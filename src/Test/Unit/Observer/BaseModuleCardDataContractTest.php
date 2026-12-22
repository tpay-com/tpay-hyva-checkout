<?php

namespace Tpay\Magento\Hyva\Test\Unit\Observer;

use DOMDocument;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Config as EventConfig;
use Magento\Framework\Event\Config\Converter;
use Magento\Framework\Event\Config\Data as EventConfigData;
use Magento\Framework\Event\Config\Reader;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment as OrderPayment;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use RuntimeException;
use Tpay\Magento\Hyva\Magewire\Payment\PlaceOrderServiceProvider;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Model\SelectedPaymentMethod;
use Tpay\Magento\Hyva\Observer\CardDataToOrderPayment;
use Tpay\Magento\Hyva\Observer\ClearCardDataSession;
use Tpay\Magento\Hyva\Test\Unit\Model\QuoteSessionTrait;
use Tpay\Magento\Hyva\Test\Unit\Model\SavedCardsTrait;
use Tpay\Magento2\Api\TpayConfigInterface;
use Tpay\Magento2\Model\ApiFacade\CardTransaction\CardOpen;
use Tpay\Magento2\Model\TpayPayment;
use Tpay\Magento2\Notification\Validator\PaymentMethod;
use Tpay\Magento2\Observer\CardDataQuoteSubmit;
use Tpay\Magento2\Service\CardDataStore;
use Tpay\Magento2\Service\TpayService;
use Tpay\Magento2\Service\TpayTokensService;
use Tpay\Magento2\Validator\AdditionalPaymentInfoValidator;
use Tpay\OpenApi\Api\TpayApi;
use Tpay\OpenApi\Api\Transactions\TransactionsApi;

class BaseModuleCardDataContractTest extends TestCase
{
    use QuoteSessionTrait;
    use SavedCardsTrait;

    private const CIPHERTEXT = 'UlNBKFBBTnxFWFB8Q1ZDfG9yaWdpbik=';
    private const INCREMENT_ID = '000000042';

    /** @var array<string, mixed> sales_order_payment.additional_information */
    private array $orderInfo = [];

    /** @var list<array<string, mixed>> additional_information of every saved order payment */
    private array $savedOrderInfo = [];

    /** @var array<string, mixed> checkout session storage of the base module */
    private array $baseSession = [];

    /** @var list<array{fields: array, transactionId: ?string}> */
    private array $apiCalls = [];

    private CardDataSession $hyvaStorage;
    private CardDataStore $baseStore;
    private OrderPayment $orderPayment;
    private object $hyvaQuote;
    private SelectedPaymentMethod $selectedPaymentMethod;
    private string $checkoutMethod = 'Tpay_Magento2_Cards';

    protected function setUp(): void
    {
        $hyvaSession = $this->createSession();
        $this->hyvaStorage = new CardDataSession($hyvaSession);
        $this->baseStore = $this->createBaseStore();
        $this->orderPayment = $this->createOrderPayment('Tpay_Magento2');
        $this->hyvaQuote = $hyvaSession->getQuote();
        $this->selectedPaymentMethod = new SelectedPaymentMethod();
    }

    public function testBaseModuleObserverRunsBeforeHyvaObserver(): void
    {
        self::assertSame(
            [CardDataQuoteSubmit::class, CardDataToOrderPayment::class],
            array_column($this->observers('sales_model_service_quote_submit_before'), 'instance')
        );
    }

    public function testNewCardCiphertextReachesTpayOnceAndIsNeverStoredInTheOrder(): void
    {
        $this->hyvaStorage->store(10, self::CIPHERTEXT);

        $this->placeOrder();

        self::assertArrayNotHasKey('card_data', $this->savedOrderInfo[0], 'order saved without the ciphertext');
        self::assertTrue((new AdditionalPaymentInfoValidator())->validateCardData($this->savedOrderInfo[0]), 'Redirect takes the card path');
        self::assertArrayNotHasKey('card_data', $this->info, 'quote saved without the ciphertext');
        self::assertFalse($this->hyvaStorage->has(10), 'Hyva session copy dropped after the order is placed');
        self::assertStringNotContainsString(self::CIPHERTEXT, json_encode($this->baseSession, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'kept encrypted in the session');

        $redirect = $this->cardOpen()->makeFullCardTransactionProcess(self::INCREMENT_ID);

        self::assertSame('https://secure.tpay.com/3ds/ta_card', $redirect);
        $sent = array_values(array_filter($this->apiCalls, fn ($call) => isset($call['fields']['cardPaymentData']['card'])));
        self::assertCount(1, $sent, 'ciphertext sent to Tpay exactly once');
        self::assertSame(self::CIPHERTEXT, $sent[0]['fields']['cardPaymentData']['card']);
        self::assertSame('ta_card', $sent[0]['transactionId']);

        foreach ($this->savedOrderInfo as $i => $info) {
            self::assertArrayNotHasKey('card_data', $info, 'save #'.$i.' of the order payment carries the ciphertext');
        }
        self::assertSame([], $this->baseSession[CardDataStore::SESSION_KEY] ?? [], 'nothing left in the session');

        $this->apiCalls = [];
        self::assertSame('magento2basic/tpay/error', $this->cardOpen()->makeFullCardTransactionProcess(self::INCREMENT_ID));
        self::assertSame([], $this->apiCalls);
    }

    public function testAbandonedPaymentLeavesNoCiphertextInTheDatabase(): void
    {
        $this->hyvaStorage->store(10, self::CIPHERTEXT);

        $this->placeOrder();

        self::assertStringNotContainsString(self::CIPHERTEXT, json_encode(
            [$this->savedOrderInfo, $this->orderInfo, $this->info],
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    public function testSavedCardOrderCarriesNoCiphertextAndNoCardFlowFlag(): void
    {
        $this->hyvaStorage->store(10, self::CIPHERTEXT);
        $this->info['card_id'] = 7;
        $this->saveCard(7, 3);

        $this->placeOrder();

        self::assertSame(7, $this->savedOrderInfo[0]['card_id']);
        self::assertArrayNotHasKey('card_data', $this->savedOrderInfo[0]);
        self::assertArrayNotHasKey(CardDataStore::CARD_FLOW_FLAG, $this->savedOrderInfo[0]);
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
    }

    public function testTransferOrderFromLegacyQuoteDoesNotTakeTheCardPath(): void
    {
        $this->checkoutMethod = 'Tpay_Magento2';
        $this->info = ['group' => 150, 'card_data' => self::CIPHERTEXT];

        $this->placeOrder();

        self::assertSame(['group' => 150], $this->savedOrderInfo[0]);
        self::assertFalse((new AdditionalPaymentInfoValidator())->validateCardData($this->savedOrderInfo[0]));
        self::assertFalse($this->baseStore->has(self::INCREMENT_ID));
        self::assertArrayNotHasKey('card_data', $this->info);
    }

    private function placeOrder(): void
    {
        $cartManagement = $this->createMock(CartManagementInterface::class);
        $cartManagement->expects($this->once())->method('placeOrder')->willReturnCallback(function () {
            $this->submitQuote();

            return 1;
        });

        (new PlaceOrderServiceProvider($cartManagement, $this->createMock(TpayPayment::class), $this->selectedPaymentMethod, $this->createMock(ObjectManagerInterface::class)))
            ->placeOrder($this->createQuote($this->checkoutMethod));

        self::assertNull($this->selectedPaymentMethod->get(10), 'not kept after the order is placed');
    }

    private function submitQuote(): void
    {
        $this->orderInfo = $this->info;

        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()->onlyMethods(['getPayment', 'getIncrementId'])->getMock();
        $order->method('getPayment')->willReturn($this->orderPayment);
        $order->method('getIncrementId')->willReturn(self::INCREMENT_ID);
        $order->setCustomerId(3);

        $this->dispatch('sales_model_service_quote_submit_before', $order);
        $this->savedOrderInfo[] = $this->orderInfo;
        $this->dispatch('sales_model_service_quote_submit_success', $order);
    }

    private function dispatch(string $eventName, Order $order): void
    {
        $instances = [
            CardDataQuoteSubmit::class => new CardDataQuoteSubmit($this->baseStore, new PaymentMethod()),
            CardDataToOrderPayment::class => new CardDataToOrderPayment($this->hyvaStorage, $this->baseStore, $this->selectedPaymentMethod, $this->createMock(PaymentHelper::class), $this->createSavedCardOwnership()),
            ClearCardDataSession::class => new ClearCardDataSession($this->hyvaStorage),
        ];

        foreach ($this->observers($eventName) as $observer) {
            if (!isset($instances[$observer['instance']])) {
                continue;
            }
            $event = new Event(['quote' => $this->hyvaQuote, 'order' => $order]);
            $event->setName($eventName);
            /** @var ObserverInterface $instance */
            $instance = $instances[$observer['instance']];
            $instance->execute(new Observer(['event' => $event]));
        }
    }

    /** @return list<array{instance: string, name: string}> */
    private function observers(string $eventName): array
    {
        $baseDir = dirname((new ReflectionClass(CardDataStore::class))->getFileName(), 2);
        $files = [
            'global' => [$baseDir.'/etc/events.xml'],
            'frontend' => [__DIR__.'/../../../etc/frontend/events.xml'],
        ];

        $reader = $this->createMock(Reader::class);
        $reader->method('read')->willReturnCallback(function ($scope) use ($files) {
            $merged = [];
            foreach ($files[$scope] ?? [] as $file) {
                $dom = new DOMDocument();
                $dom->load($file);
                $merged = array_replace_recursive($merged, (new Converter())->convert($dom));
            }

            return $merged;
        });
        $scope = $this->createMock(ScopeInterface::class);
        $scope->method('getCurrentScope')->willReturn('frontend');
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);

        $observers = (new EventConfig(new EventConfigData($reader, $scope, $cache, 'event_config_cache', new Json())))->getObservers($eventName);

        return array_values(array_filter($observers, fn ($observer) => empty($observer['disabled'])));
    }

    private function createBaseStore(): CardDataStore
    {
        $session = $this->getMockBuilder(\Magento\Checkout\Model\Session::class)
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

        return new CardDataStore($session, $encryptor, $this->createTpayService());
    }

    private function createTpayService(): TpayService
    {
        $service = $this->createMock(TpayService::class);
        $service->method('getPayment')->willReturnCallback(fn () => $this->orderPayment);
        $service->method('saveOrderPayment')->willReturnCallback(function ($payment) {
            $this->savedOrderInfo[] = $this->orderInfo;

            return $payment;
        });

        return $service;
    }

    private function cardOpen(): CardOpen
    {
        $tpay = $this->getMockBuilder(TpayPayment::class)->disableOriginalConstructor()->onlyMethods(['getTpayFormData', 'getCustomerId', 'isCustomerGuest'])->getMock();
        $tpay->method('getTpayFormData')->willReturn(array_fill_keys([
            'amount', 'description', 'crc', 'email', 'name', 'phone', 'address', 'zip', 'city', 'country', 'ip', 'userAgent',
            'result_url', 'return_url', 'return_error_url',
        ], '1'));
        $tpay->method('isCustomerGuest')->willReturn(true);

        $transactions = $this->createMock(TransactionsApi::class);
        $transactions->method('createTransaction')->willReturnCallback(function ($fields) {
            $this->apiCalls[] = ['fields' => $fields, 'transactionId' => null];

            return ['result' => 'success', 'transactionId' => 'ta_card'];
        });
        $transactions->method('createPaymentByTransactionId')->willReturnCallback(function ($fields, $transactionId) {
            $this->apiCalls[] = ['fields' => $fields, 'transactionId' => $transactionId];

            return ['result' => 'success', 'transactionPaymentUrl' => 'https://secure.tpay.com/3ds/'.$transactionId, 'payments' => ['status' => 'pending']];
        });
        $api = $this->createMock(TpayApi::class);
        $api->method('transactions')->willReturn($transactions);

        $factory = $this->getMockBuilder('Tpay\OpenApi\Api\TpayApiFactory')->disableOriginalConstructor()->setMethods(['create'])->getMock();
        $factory->method('create')->willReturn($api);

        $config = $this->createMock(TpayConfigInterface::class);
        $config->method('getCardSaveEnabled')->willReturn(false);

        return new CardOpen($tpay, $config, $this->createMock(TpayTokensService::class), $this->createTpayService(), $factory, $this->baseStore, new NullLogger());
    }

    private function createOrderPayment(string $method): OrderPayment
    {
        $payment = $this->getMockBuilder(OrderPayment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAdditionalInformation', 'unsAdditionalInformation', 'getAdditionalInformation', 'getMethod', 'getData', 'setData'])
            ->getMock();
        $payment->method('setAdditionalInformation')->willReturnCallback(function ($key, $value = null) use ($payment) {
            $this->orderInfo[$key] = $value;

            return $payment;
        });
        $payment->method('unsAdditionalInformation')->willReturnCallback(function ($key = null) use ($payment) {
            unset($this->orderInfo[$key]);

            return $payment;
        });
        $payment->method('getAdditionalInformation')->willReturnCallback(fn ($key = null) => null === $key ? $this->orderInfo : ($this->orderInfo[$key] ?? null));
        $payment->method('getData')->willReturnCallback(fn ($key = '') => '' === $key ? ['method' => $method, 'additional_information' => $this->orderInfo] : null);
        $payment->method('setData')->willReturnCallback(function ($data) use ($payment) {
            if (!is_array($data)) {
                throw new RuntimeException('unexpected setData() call');
            }
            $this->orderInfo = $data['additional_information'];

            return $payment;
        });
        $payment->method('getMethod')->willReturn($method);

        return $payment;
    }
}
