<?php

namespace Tpay\Magento\Hyva\Test\Unit\Payment\Method;

use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use Tpay\Magento\Hyva\Model\CardDataSession;
use Tpay\Magento\Hyva\Payment\Method\TpayCard;
use Tpay\Magento\Hyva\Test\Unit\Model\CheckoutSessionFake;
use Tpay\Magento\Hyva\Test\Unit\Model\QuoteSessionTrait;
use Tpay\Magento\Hyva\Test\Unit\Model\SavedCardsTrait;
use Tpay\Magento2\Model\ApiFacade\TpayConfig\CardConfigFacade;
use Tpay\Magento2\Provider\ConfigurationProvider;

class TpayCardTest extends TestCase
{
    use QuoteSessionTrait;
    use SavedCardsTrait;

    private const CUSTOMER_ID = 3;
    private const OTHER_CUSTOMER_ID = 4;
    private const CIPHERTEXT = 'UlNBKFBBTnxFWFB8Q1ZDfG9yaWdpbik=';

    public function testCiphertextIsNotStoredInTheQuote(): void
    {
        $session = $this->createSession();
        $component = $this->createComponent($session);

        $component->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        self::assertArrayNotHasKey('card_data', $this->info);
        self::assertGreaterThan(0, $this->quoteSaves);
        self::assertTrue($component->hasToken);
        self::assertSame(self::CIPHERTEXT, (new CardDataSession($session))->get(10));
    }

    public function testCiphertextIsNotRestoredIntoPublicPropertiesOnAnotherDevice(): void
    {
        $this->createComponent()->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);
        $this->info['card_data'] = self::CIPHERTEXT;

        $other = $this->createComponent();
        $other->mount();

        foreach ((new ReflectionClass(TpayCard::class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || !$property->isInitialized($other)) {
                continue;
            }
            self::assertStringNotContainsString(self::CIPHERTEXT, json_encode($property->getValue($other)), $property->getName());
        }
        self::assertFalse($other->hasToken);
        self::assertSame('new_card', $other->saved);
    }

    public function testCiphertextIsRestoredAsAFlagInTheSameSession(): void
    {
        $session = $this->createSession();
        $this->createComponent($session)->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        $component = $this->createComponent($session);
        $component->mount();

        self::assertTrue($component->hasToken);
    }

    public function testLegacyCiphertextIsRemovedFromTheQuote(): void
    {
        $this->info['card_data'] = self::CIPHERTEXT;
        $component = $this->createComponent();

        $component->updated('new_card', 'saved');

        self::assertArrayNotHasKey('card_data', $this->info);
    }

    public function testClientCannotInjectCiphertextThroughPublicState(): void
    {
        $session = $this->createSession();
        $component = $this->createComponent($session);
        $component->hasToken = true;

        $component->updated(true, 'hasToken');

        self::assertFalse($component->hasToken);
        self::assertArrayNotHasKey('card_data', $this->info);
        self::assertFalse((new CardDataSession($session))->has(10));
    }

    public function testClearToken(): void
    {
        $session = $this->createSession();
        $component = $this->createComponent($session);
        $component->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        $component->clearToken();

        self::assertFalse($component->hasToken);
        self::assertFalse((new CardDataSession($session))->has(10));
    }

    public function testCardMethodClearsTransferAndBlikData(): void
    {
        $this->info += ['group' => 150, 'blik_code' => '123456', 'blik_alias' => 'on'];

        $this->createComponent()->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        self::assertNull($this->info['group']);
        self::assertSame('', $this->info['blik_code']);
        self::assertSame('', $this->info['blik_alias']);
    }

    public function testMountWithoutSavedCard(): void
    {
        foreach ([false, null, '', '0', 'abc'] as $cardId) {
            $this->info = ['card_id' => $cardId];
            $component = $this->createComponent();
            $component->mount();

            self::assertSame('new_card', $component->saved, var_export($cardId, true));
        }

        $this->saveCard(7, self::CUSTOMER_ID);
        $this->info = ['card_id' => '7'];
        $component = $this->createComponent($this->createCustomerSession());
        $component->mount();
        self::assertSame(7, $component->saved);
    }

    public function testMountDoesNotPreselectCardOfAnotherCustomer(): void
    {
        $this->saveCard(7, self::OTHER_CUSTOMER_ID);
        $this->info = ['card_id' => '7'];

        $component = $this->createComponent($this->createCustomerSession());
        $component->mount();

        self::assertSame('new_card', $component->saved);
    }

    public function testOwnSavedCardCanBeSelected(): void
    {
        $this->saveCard(7, self::CUSTOMER_ID);
        $component = $this->createComponent($this->createCustomerSession());
        $component->saved = '7';

        $component->updated('7', 'saved');

        self::assertSame(7, $component->saved);
        self::assertSame(7, $this->info['card_id']);
    }

    /** @dataProvider provideCardsNotOwnedByTheCustomer */
    public function testSavedCardNotOwnedByTheCustomerCannotBeSelected(int|string $cardId, ?int $customerId): void
    {
        $this->saveCard(7, self::OTHER_CUSTOMER_ID);
        $this->saveCard(8, self::CUSTOMER_ID, null);
        $this->saveCard(9, self::CUSTOMER_ID);
        $component = $this->createComponent($this->createCustomerSession($customerId));
        $component->saved = $cardId;

        $component->updated($cardId, 'saved');

        self::assertSame('new_card', $component->saved);
        self::assertNull($this->info['card_id']);
    }

    public static function provideCardsNotOwnedByTheCustomer(): iterable
    {
        yield 'card of another customer' => [7, self::CUSTOMER_ID];
        yield 'card of another customer as string' => ['7', self::CUSTOMER_ID];
        yield 'card without token' => [8, self::CUSTOMER_ID];
        yield 'card that does not exist' => [99, self::CUSTOMER_ID];
        yield 'own card for a guest quote' => [9, null];
        yield 'not a card id' => ['9 OR 1=1', self::CUSTOMER_ID];
        yield 'zero' => [0, self::CUSTOMER_ID];
    }

    public function testEvaluationFailsForCardOfAnotherCustomer(): void
    {
        $this->saveCard(7, self::OTHER_CUSTOMER_ID);
        $component = $this->createComponent($this->createCustomerSession());
        $component->saved = 7;

        $this->expectExceptionMessage('evaluation failed');
        $component->evaluateCompletion($this->createEvaluationFactory());
    }

    public function testEvaluationFailsForCardOfAnotherCustomerStoredInTheQuote(): void
    {
        $this->saveCard(7, self::OTHER_CUSTOMER_ID);
        $this->info['card_id'] = 7;
        $session = $this->createCustomerSession();
        (new CardDataSession($session))->store(10, self::CIPHERTEXT);
        $component = $this->createComponent($session);

        $this->expectExceptionMessage('evaluation failed');
        $component->evaluateCompletion($this->createEvaluationFactory());
    }

    public function testEvaluationPassesForOwnSavedCard(): void
    {
        $this->saveCard(7, self::CUSTOMER_ID);
        $component = $this->createComponent($this->createCustomerSession());
        $component->saved = 7;
        $component->updated(7, 'saved');

        $this->expectExceptionMessage('evaluation passed');
        $component->evaluateCompletion($this->createEvaluationFactory());
    }

    public function testEvaluationRequiresCiphertextFromThisSession(): void
    {
        $this->info['card_data'] = self::CIPHERTEXT;
        $component = $this->createComponent(null, 'Tpay_Magento2_Cards');
        $component->hasToken = true;

        $this->expectExceptionMessage('evaluation failed');
        $component->evaluateCompletion($this->createEvaluationFactory());
    }

    public function testEvaluationPassesWithCiphertextFromThisSession(): void
    {
        $session = $this->createSession('Tpay_Magento2_Cards');
        $component = $this->createComponent($session);
        $component->preserveToken(self::CIPHERTEXT, 'tpay-visa-icon', '4242', false);

        $this->expectExceptionMessage('evaluation passed');
        $component->evaluateCompletion($this->createEvaluationFactory());
    }

    public function testMaliciousMetadataIsNotStored(): void
    {
        $component = $this->createComponent();

        $component->preserveToken('tok', 'tpay-visa" data-x="1-icon', '12<b>34', true);

        self::assertTrue($this->info['card_save']);
        self::assertFalse($this->info['short_code']);
        self::assertSame('undefined', $this->info['card_vendor']);
        self::assertSame('', $component->suffix);
        self::assertSame('', $component->type);
        self::assertArrayNotHasKey('card_data', $this->info);
    }

    /** @dataProvider provideInvalidMetadata */
    public function testInvalidMetadataIsCleared(string $type, string $suffix): void
    {
        $component = $this->createComponent();

        $component->preserveToken('tok', $type, $suffix, true);

        self::assertFalse($this->info['short_code']);
        self::assertSame('undefined', $this->info['card_vendor']);
        self::assertSame('', $component->suffix);
        self::assertSame('', $component->type);
    }

    public static function provideInvalidMetadata(): iterable
    {
        yield 'no dash (explode without index 1)' => ['visa', '123'];
        yield 'unsupported vendor' => ['tpay-evil-icon', '12345'];
        yield 'vendor with markup' => ['tpay-<svg/onload=alert(1)>-icon', '<img src=x onerror=alert(1)>'];
        yield 'uppercase vendor' => ['tpay-VISA-icon', '42a2'];
        yield 'empty' => ['', ''];
        yield 'trailing newline' => ["tpay-visa-icon\n", "4242\n"];
    }

    public function testValidMetadataIsStored(): void
    {
        $component = $this->createComponent();

        $component->preserveToken('tok', 'tpay-visa-icon', '4242', true);

        self::assertTrue($this->info['card_save']);
        self::assertSame('4242', $this->info['short_code']);
        self::assertSame('visa', $this->info['card_vendor']);
        self::assertSame('4242', $component->suffix);
        self::assertSame('tpay-visa-icon', $component->type);
    }

    /** @dataProvider provideSupportedVendors */
    public function testAllSupportedVendorsAreAccepted(string $vendor): void
    {
        $component = $this->createComponent();

        $component->preserveToken('tok', 'tpay-'.$vendor.'-icon', '0001', true);

        self::assertSame($vendor, $this->info['card_vendor']);
    }

    public static function provideSupportedVendors(): iterable
    {
        foreach (TpayCard::SUPPORTED_VENDORS as $vendor) {
            yield $vendor => [$vendor];
        }
    }

    public function testDirectPropertyUpdateIsSanitized(): void
    {
        $component = $this->createComponent();
        $component->saved = 'new_card';
        $component->save = true;
        $component->suffix = '"><script>alert(1)</script>';
        $component->type = 'x-"><script>alert(1)</script>';

        $component->updated($component->suffix, 'suffix');

        self::assertFalse($this->info['short_code']);
        self::assertSame('undefined', $this->info['card_vendor']);
        self::assertSame('', $component->suffix);
        self::assertSame('', $component->type);
    }

    public function testMetadataIsNotStoredWithoutSave(): void
    {
        $component = $this->createComponent();
        $this->info['card_save'] = true;

        $component->preserveToken('tok', 'tpay-visa-icon', '4242', false);

        self::assertArrayNotHasKey('card_save', $this->info);
        self::assertArrayNotHasKey('short_code', $this->info);
        self::assertArrayNotHasKey('card_vendor', $this->info);
    }

    private function createEvaluationFactory(): EvaluationResultFactory
    {
        $factory = $this->createMock(EvaluationResultFactory::class);
        $factory->method('createSuccess')->willThrowException(new RuntimeException('evaluation passed'));
        $factory->method('createErrorMessageEvent')->willThrowException(new RuntimeException('evaluation failed'));

        return $factory;
    }

    private function createCustomerSession(?int $customerId = self::CUSTOMER_ID): CheckoutSessionFake
    {
        $session = $this->createSession();
        $session->getQuote()->setCustomerId($customerId);

        return $session;
    }

    private function createComponent(?CheckoutSessionFake $session = null, string $method = 'Tpay_Magento2_Cards'): TpayCard
    {
        $session ??= $this->createSession($method);

        $component = new TpayCard(
            $session,
            $this->createQuoteRepository(),
            $this->createMock(ConfigurationProvider::class),
            $this->createMock(CardConfigFacade::class),
            new CardDataSession($session),
            $this->createSavedCardOwnership()
        );
        $component->saved = 'new_card';

        return $component;
    }
}
