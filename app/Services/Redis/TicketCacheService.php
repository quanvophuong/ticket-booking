<?php

namespace App\Services\Redis;

use App\Models\Ticket;
use App\Services\Contracts\TicketCacheServiceInterface;
use Closure;
use Illuminate\Support\Facades\Cache;

class TicketCacheService implements TicketCacheServiceInterface
{
    private const DETAIL_PREFIX = 'tickets:detail:';

    private const LIST_VERSION_KEY = 'tickets:list:version';

    private const DETAIL_TTL_SECONDS = 60;

    private const LIST_TTL_SECONDS = 20;

    private const JITTER_MAX_SECONDS = 10;

    public function rememberTicket(int $ticketId, Closure $loader): Ticket
    {
        $key = self::DETAIL_PREFIX.$ticketId;
        $cached = Cache::get($key);

        if ($cached instanceof Ticket) {
            return $cached;
        }

        return Cache::lock("lock:{$key}", 5)->block(3, function () use ($key, $loader): Ticket {
            $cachedInsideLock = Cache::get($key);

            if ($cachedInsideLock instanceof Ticket) {
                return $cachedInsideLock;
            }

            /** @var Ticket $ticket */
            $ticket = $loader();
            Cache::put($key, $ticket, $this->ttlWithJitter(self::DETAIL_TTL_SECONDS));

            return $ticket;
        });
    }

    public function rememberList(string $cacheKeySuffix, Closure $loader): mixed
    {
        $version = (int) Cache::get(self::LIST_VERSION_KEY, 1);
        $key = "tickets:list:v{$version}:{$cacheKeySuffix}";
        $cached = Cache::get($key);

        if (! empty($cached)) {
            return $cached;
        }

        return Cache::lock("lock:{$key}", 5)->block(3, function () use ($key, $loader): mixed {
            $cachedInsideLock = Cache::get($key);

            if (! empty($cachedInsideLock)) {
                return $cachedInsideLock;
            }

            $result = $loader();
            Cache::put($key, $result, $this->ttlWithJitter(self::LIST_TTL_SECONDS));

            return $result;
        });
    }

    public function invalidateTicketDetail(int $ticketId): void
    {
        Cache::forget(self::DETAIL_PREFIX.$ticketId);
    }

    public function invalidateTicket(int $ticketId): void
    {
        $this->invalidateTicketDetail($ticketId);
        $this->invalidateList();
    }

    public function invalidateList(): void
    {
        if (! Cache::has(self::LIST_VERSION_KEY)) {
            Cache::forever(self::LIST_VERSION_KEY, 2);

            return;
        }

        Cache::increment(self::LIST_VERSION_KEY);
    }

    private function ttlWithJitter(int $baseSeconds): int
    {
        return $baseSeconds + random_int(0, self::JITTER_MAX_SECONDS);
    }
}
