<?php

namespace App\Services\Redis;

use App\Exceptions\ApiProblemException;
use App\Models\Ticket;
use App\Services\Contracts\RedisStockServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class RedisStockService implements RedisStockServiceInterface
{
    private const STOCK_KEY_PREFIX = 'tb:tickets:stock:';

    private const STOCK_TTL_SECONDS = 3600;

    private const LUA_DEDUCT_STOCK = <<<'LUA'
for i = 1, #KEYS do
    local current = redis.call('GET', KEYS[i])
    if not current then
        return { -2, i, 0 }
    end
    if tonumber(current) < tonumber(ARGV[i]) then
        return { -1, i, tonumber(current) }
    end
end
for i = 1, #KEYS do
    redis.call('DECRBY', KEYS[i], tonumber(ARGV[i]))
end
return { 1, 0, 0 }
LUA;

    private const LUA_RESTORE_STOCK = <<<'LUA'
for i = 1, #KEYS do
    if redis.call('EXISTS', KEYS[i]) == 1 then
        redis.call('INCRBY', KEYS[i], tonumber(ARGV[i]))
    end
end
return 1
LUA;

    private const LUA_DEDUCT_IF_PRESENT = <<<'LUA'
for i = 1, #KEYS do
    local current = redis.call('GET', KEYS[i])
    if current then
        local nextVal = tonumber(current) - tonumber(ARGV[i])
        if nextVal < 0 then
            nextVal = 0
        end
        redis.call('SET', KEYS[i], tostring(nextVal), 'KEEPTTL')
    end
end
return 1
LUA;

    public function deductStock(array $quantitiesByTicket): void
    {
        if (empty($quantitiesByTicket)) {
            return;
        }

        ksort($quantitiesByTicket);

        $ticketIds = array_keys($quantitiesByTicket);
        $keys = array_map(fn (int $id): string => $this->stockKey($id), $ticketIds);
        $args = array_map(fn (int $qty): string => (string) $qty, array_values($quantitiesByTicket));

        $attempts = 0;
        $maxAttempts = 2;

        while ($attempts < $maxAttempts) {
            $attempts++;
            $result = $this->evalLua(self::LUA_DEDUCT_STOCK, $keys, $args);
            $status = (int) data_get($result, 0, 0);

            if ($status === 1) {
                return;
            }

            if ($status === -2 && $attempts < $maxAttempts) {
                $this->warmStockKeys($ticketIds);

                continue;
            }

            if ($status === -1) {
                $failIndex = max(0, (int) data_get($result, 1, 1) - 1);
                $failedTicketId = (int) data_get($ticketIds, $failIndex, 0);
                $requestedQty = (int) data_get($quantitiesByTicket, $failedTicketId, 0);
                $availableStock = max(0, (int) data_get($result, 2, 0));

                if ($availableStock === 0) {
                    throw new ApiProblemException(
                        detail: "Ticket #{$failedTicketId} is sold out.",
                        status: 409,
                        title: 'Ticket Sold Out',
                        type: 'ticket-sold-out',
                        errorCode: 'TICKET_SOLD_OUT',
                        extensions: ['ticket_id' => $failedTicketId],
                    );
                }

                throw new ApiProblemException(
                    detail: "Insufficient stock for Ticket #{$failedTicketId}. Requested {$requestedQty}, available {$availableStock}.",
                    status: 409,
                    title: 'Insufficient Stock',
                    type: 'insufficient-stock',
                    errorCode: 'INSUFFICIENT_STOCK',
                    extensions: [
                        'ticket_id' => $failedTicketId,
                        'requested_quantity' => $requestedQty,
                        'available_stock' => $availableStock,
                    ],
                );
            }
        }

        throw new ApiProblemException(
            detail: 'Unable to synchronize ticket stock in Redis. Please retry.',
            status: 503,
            title: 'Stock Sync Conflict',
            type: 'stock-sync-conflict',
            errorCode: 'STOCK_SYNC_CONFLICT',
        );
    }

    public function restoreStock(array $quantitiesByTicket): void
    {
        if (empty($quantitiesByTicket)) {
            return;
        }

        ksort($quantitiesByTicket);

        $keys = array_map(fn (int $id): string => $this->stockKey($id), array_keys($quantitiesByTicket));
        $args = array_map(fn (int $qty): string => (string) $qty, array_values($quantitiesByTicket));

        $this->evalLua(self::LUA_RESTORE_STOCK, $keys, $args);
    }

    public function deductStockIfPresent(array $quantitiesByTicket): void
    {
        if (empty($quantitiesByTicket)) {
            return;
        }

        ksort($quantitiesByTicket);

        $keys = array_map(fn (int $id): string => $this->stockKey($id), array_keys($quantitiesByTicket));
        $args = array_map(fn (int $qty): string => (string) $qty, array_values($quantitiesByTicket));

        $this->evalLua(self::LUA_DEDUCT_IF_PRESENT, $keys, $args);
    }

    public function syncTicketStock(int $ticketId, int $availableStock): void
    {
        Redis::connection()->setex(
            $this->stockKey($ticketId),
            self::STOCK_TTL_SECONDS,
            (string) max(0, $availableStock),
        );
    }

    public function invalidateTicketStock(int $ticketId): void
    {
        Redis::connection()->del($this->stockKey($ticketId));
    }

    /**
     * @param  array<int, int>  $ticketIds
     */
    private function warmStockKeys(array $ticketIds): void
    {
        foreach ($ticketIds as $ticketId) {
            $key = $this->stockKey($ticketId);
            $redis = Redis::connection();

            if (! blank($redis->get($key))) {
                continue;
            }

            Cache::lock("lock:tickets:stock:init:{$ticketId}", 5)->block(3, function () use ($ticketId, $key, $redis): void {
                if (! blank($redis->get($key))) {
                    return;
                }

                $ticket = Ticket::query()
                    ->select(['id', 'available_stock', 'status'])
                    ->find($ticketId);

                if (empty($ticket)) {
                    throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
                }

                $stock = $ticket->status === Ticket::STATUS_SOLD_OUT ? 0 : max(0, (int) $ticket->available_stock);
                $redis->setex($key, self::STOCK_TTL_SECONDS, (string) $stock);
            });
        }
    }

    /**
     * @param  array<int, string>  $keys
     * @param  array<int, string>  $args
     * @return array<int, mixed>
     */
    private function evalLua(string $script, array $keys, array $args): array
    {
        $client = Redis::connection()->client();
        $result = $client->eval($script, array_merge($keys, $args), count($keys));

        return is_array($result) ? $result : [$result];
    }

    private function stockKey(int $ticketId): string
    {
        return self::STOCK_KEY_PREFIX.$ticketId;
    }
}
