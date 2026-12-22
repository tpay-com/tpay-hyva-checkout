<?php

namespace Tpay\Magento\Hyva\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tpay\Magento\Hyva\Model\SavedCardOwnership;
use Tpay\Magento2\Api\TokenRepositoryInterface;

class SavedCardOwnershipTest extends TestCase
{
    use SavedCardsTrait;

    protected function setUp(): void
    {
        $this->saveCard(7, 3);
        $this->saveCard(8, 4);
        $this->saveCard(9, 3, null);
        $this->saveCard(10, 3, '');
    }

    public function testOwnCard(): void
    {
        $ownership = $this->createSavedCardOwnership();

        self::assertTrue($ownership->isOwnedBy(7, 3));
        self::assertTrue($ownership->isOwnedBy('7', '3'));
    }

    /** @dataProvider provideNotOwned */
    public function testNotOwned(mixed $cardId, mixed $customerId): void
    {
        self::assertFalse($this->createSavedCardOwnership()->isOwnedBy($cardId, $customerId));
    }

    public static function provideNotOwned(): iterable
    {
        yield 'card of another customer' => [8, 3];
        yield 'card that does not exist' => [99, 3];
        yield 'card without token' => [9, 3];
        yield 'card with empty token' => [10, 3];
        yield 'guest' => [7, null];
        yield 'customer id 0' => [7, 0];
        yield 'customer id with suffix' => [7, '3abc'];
        yield 'card id 0' => [0, 3];
        yield 'negative card id' => [-7, 3];
        yield 'card id with suffix' => ['7abc', 3];
        yield 'card id with newline' => ["7\n", 3];
        yield 'card id as float' => [7.0, 3];
        yield 'new card' => ['new_card', 3];
        yield 'base module "no saved card"' => [false, 3];
        yield 'array' => [[7], 3];
    }

    public function testRepositoryErrorMeansNotOwned(): void
    {
        $repository = $this->createMock(TokenRepositoryInterface::class);
        $repository->method('getById')->willThrowException(new RuntimeException('db'));

        self::assertFalse((new SavedCardOwnership($repository))->isOwnedBy(7, 3));
    }
}
