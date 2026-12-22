<?php

namespace Tpay\Magento\Hyva\Test\Unit\ViewModel;

use Magento\Checkout\Model\Session as SessionCheckout;
use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\ViewModel\TpayCards;
use Tpay\Magento2\Provider\ConfigurationProvider;

class TpayCardsTest extends TestCase
{
    private const VALID_KEY = 'LS0tLS1CRUdJTiBQVUJMSUMgS0VZLS0tLS0KTUlHZk1BMEdDU3FHU0liM0RRRUJBUVVBQTRHTkFEQ0JpUUtCZ1FDY0tFMm5aT2ZZTGJYTwotLS0tLUVORCBQVUJMSUMgS0VZLS0tLS0=';

    /** @dataProvider provideInvalidKeys */
    public function testInvalidKeyIsRejected(?string $configured): void
    {
        self::assertSame('', $this->createViewModel($configured)->getPublicKey());
    }

    public static function provideInvalidKeys(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'whitespace only' => ["  \n "];
        yield 'attribute breakout' => ['abc" onmouseover="alert(1)'];
        yield 'tag injection' => ['"><script>alert(document.domain)</script>'];
        yield 'valid prefix + payload' => [self::VALID_KEY.'"><img src=x onerror=alert(1)>'];
        yield 'single quote' => ["abcd'efgh"];
        yield 'padding in the middle' => ['ab==cd'];
        yield 'too much padding' => ['abc==='];
        yield 'url-safe alphabet' => ['ab-_cd'];
    }

    public function testValidKeyIsReturnedUnchanged(): void
    {
        self::assertSame(self::VALID_KEY, $this->createViewModel(self::VALID_KEY)->getPublicKey());
    }

    public function testWhitespaceInValidKeyIsRemoved(): void
    {
        $wrapped = '  '.chunk_split(self::VALID_KEY, 64, "\r\n")."\n";

        self::assertSame(self::VALID_KEY, $this->createViewModel($wrapped)->getPublicKey());
    }

    private function createViewModel(?string $rsaKey): TpayCards
    {
        $config = $this->createMock(ConfigurationProvider::class);
        $config->method('getRSAKey')->willReturn($rsaKey);

        return new TpayCards($this->createMock(SessionCheckout::class), $config);
    }
}
