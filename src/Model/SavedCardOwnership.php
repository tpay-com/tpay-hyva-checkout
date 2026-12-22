<?php

declare(strict_types=1);

namespace Tpay\Magento\Hyva\Model;

use Magento\Framework\DataObject;
use Throwable;
use Tpay\Magento2\Api\TokenRepositoryInterface;

class SavedCardOwnership
{
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
        // phpcs:ignore
    ) {}

    public static function isCardId(mixed $cardId): bool
    {
        return (is_int($cardId) || (is_string($cardId) && 1 === preg_match('/^[0-9]+\z/', $cardId))) && (int) $cardId > 0;
    }

    public function isOwnedBy(mixed $cardId, null|int|string $customerId): bool
    {
        if (!self::isCardId($cardId) || null === $customerId || !self::isCardId((string) $customerId)) {
            return false;
        }

        try {
            $token = $this->tokenRepository->getById((int) $cardId);
        } catch (Throwable $exception) {
            return false;
        }

        return $token instanceof DataObject
            && (string) (int) $customerId === (string) $token->getData('cli_id')
            && !empty($token->getData('cli_auth'));
    }
}
