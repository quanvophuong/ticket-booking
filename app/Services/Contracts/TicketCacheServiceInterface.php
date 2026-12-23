<?php

namespace App\Services\Contracts;

use App\Models\Ticket;
use Closure;

interface TicketCacheServiceInterface
{
    public function rememberTicket(int $ticketId, Closure $loader): Ticket;

    /**
     * @template T
     *
     * @param  Closure(): T  $loader
     * @return T
     */
    public function rememberList(string $cacheKeySuffix, Closure $loader): mixed;

    public function invalidateTicketDetail(int $ticketId): void;

    public function invalidateTicket(int $ticketId): void;

    public function invalidateList(): void;
}
