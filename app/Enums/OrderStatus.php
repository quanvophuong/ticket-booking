<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function holdsStock(): bool
    {
        return match ($this) {
            self::PENDING, self::PAID => true,
            self::CANCELLED, self::EXPIRED => false,
        };
    }

    public function releasesStock(): bool
    {
        return ! $this->holdsStock();
    }

    public function canTransitionTo(self $target): bool
    {
        return $this !== $target;
    }

    public function syncedPaymentStatusOnTransition(self $target): ?PaymentStatus
    {
        if ($target === self::PAID && in_array($this, [self::PENDING, self::CANCELLED, self::EXPIRED], true)) {
            return PaymentStatus::COMPLETED;
        }

        if ($this === self::PAID && $target->releasesStock()) {
            return PaymentStatus::REFUNDED;
        }

        return null;
    }
}
