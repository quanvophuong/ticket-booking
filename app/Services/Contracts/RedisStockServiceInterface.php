<?php

namespace App\Services\Contracts;

interface RedisStockServiceInterface
{
    /**
     * Atomically check and deduct stock for one or more tickets in Redis via Lua script.
     *
     * @param  array<int, int>  $quantitiesByTicket  Map of [ticket_id => quantity] sorted by ticket_id
     */
    public function deductStock(array $quantitiesByTicket): void;

    /**
     * Atomically restore stock in Redis (compensation on DB rollback or order cancellation).
     *
     * @param  array<int, int>  $quantitiesByTicket  Map of [ticket_id => quantity]
     */
    public function restoreStock(array $quantitiesByTicket): void;

    /**
     * Atomically decrement existing Redis stock keys (clamped at 0) without failing on missing keys.
     *
     * @param  array<int, int>  $quantitiesByTicket  Map of [ticket_id => quantity]
     */
    public function deductStockIfPresent(array $quantitiesByTicket): void;

    public function syncTicketStock(int $ticketId, int $availableStock): void;

    public function invalidateTicketStock(int $ticketId): void;
}
