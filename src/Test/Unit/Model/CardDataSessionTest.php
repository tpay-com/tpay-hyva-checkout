<?php

namespace Tpay\Magento\Hyva\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Model\CardDataSession;

class CardDataSessionTest extends TestCase
{
    private const CIPHERTEXT = 'QUJDRA+/ZGVm==';

    public function testStoredCiphertextIsReturnedOnlyForItsQuote(): void
    {
        $storage = new CardDataSession($session = new CheckoutSessionFake());

        self::assertTrue($storage->store(10, self::CIPHERTEXT));

        self::assertSame(self::CIPHERTEXT, $storage->get(10));
        self::assertSame(self::CIPHERTEXT, $storage->get('10'));
        self::assertTrue($storage->has(10));
        self::assertNull($storage->get(11));
        self::assertNull($storage->get(null));
        self::assertSame(['quote_id' => '10', 'card_data' => self::CIPHERTEXT], $session->values[CardDataSession::SESSION_KEY]);
    }

    public function testAnotherSessionDoesNotSeeTheCiphertext(): void
    {
        (new CardDataSession(new CheckoutSessionFake()))->store(10, self::CIPHERTEXT);

        self::assertNull((new CardDataSession(new CheckoutSessionFake()))->get(10));
    }

    /** @dataProvider provideInvalidCiphertext */
    public function testInvalidCiphertextIsRejectedAndClearsThePreviousOne(string $cardData): void
    {
        $storage = new CardDataSession($session = new CheckoutSessionFake());
        $storage->store(10, self::CIPHERTEXT);

        self::assertFalse($storage->store(10, $cardData));

        self::assertFalse($storage->has(10));
        self::assertArrayNotHasKey(CardDataSession::SESSION_KEY, $session->values);
    }

    public static function provideInvalidCiphertext(): iterable
    {
        yield 'empty' => [''];
        yield 'markup' => ['"><script>alert(1)</script>'];
        yield 'plain text with separators' => ['4111111111111111|12/30|123|https://shop'];
        yield 'trailing newline' => [self::CIPHERTEXT."\n"];
        yield 'too long' => [str_repeat('A', CardDataSession::MAX_LENGTH + 1)];
    }

    public function testNoQuoteNoStorage(): void
    {
        $storage = new CardDataSession($session = new CheckoutSessionFake());

        self::assertFalse($storage->store(null, self::CIPHERTEXT));
        self::assertFalse($storage->store(0, self::CIPHERTEXT));
        self::assertSame([], $session->values);
    }

    public function testTamperedSessionValueIsIgnored(): void
    {
        $session = new CheckoutSessionFake();
        $session->values[CardDataSession::SESSION_KEY] = ['quote_id' => '10', 'card_data' => '<b>x</b>'];

        self::assertNull((new CardDataSession($session))->get(10));
    }

    public function testClear(): void
    {
        $storage = new CardDataSession(new CheckoutSessionFake());
        $storage->store(10, self::CIPHERTEXT);

        $storage->clear();

        self::assertFalse($storage->has(10));
    }
}
