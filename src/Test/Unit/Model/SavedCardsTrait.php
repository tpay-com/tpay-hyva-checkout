<?php

namespace Tpay\Magento\Hyva\Test\Unit\Model;

use Magento\Framework\DataObject;
use Tpay\Magento\Hyva\Model\SavedCardOwnership;
use Tpay\Magento2\Api\Data\TokensInterface;
use Tpay\Magento2\Api\TokenRepositoryInterface;

trait SavedCardsTrait
{
    /** @var array<int, array<string, mixed>> */
    private array $savedCards = [];

    private function saveCard(int $cardId, int $customerId, ?string $token = 'cli-auth-token'): void
    {
        $this->savedCards[$cardId] = ['id' => $cardId, 'cli_id' => (string) $customerId, 'cli_auth' => $token];
    }

    private function createSavedCardOwnership(): SavedCardOwnership
    {
        $repository = $this->createMock(TokenRepositoryInterface::class);
        $repository->method('getById')->willReturnCallback(fn (int $id) => $this->createToken($this->savedCards[$id] ?? []));

        return new SavedCardOwnership($repository);
    }

    private function createToken(array $data): TokensInterface
    {
        return new class ($data) extends DataObject implements TokensInterface {
            public function setCustomerId(string $id)
            {
                return $this->setData('cli_id', $id);
            }

            public function setToken(string $token)
            {
                return $this->setData('cli_auth', $token);
            }

            public function setShortCode(string $shortCode)
            {
                return $this->setData('short_code', $shortCode);
            }

            public function setCreationTime()
            {
                return $this;
            }

            public function setCrc(?string $crc = null)
            {
                return $this->setData('crc', $crc);
            }

            public function setVendor(?string $vendor = null)
            {
                return $this->setData('vendor', $vendor);
            }
        };
    }
}
