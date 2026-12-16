<?php

namespace App\Services\Contracts;

use App\Models\Order;
use Illuminate\Support\Collection;

interface BackofficeOrderServiceInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Order>}
     */
    public function listOrdersForDataTable(array $params): array;

    public function getOrderById(int $id): Order;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createOrder(array $data): Order;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateOrder(int $id, array $data): Order;

    public function deleteOrder(int $id): void;
}
