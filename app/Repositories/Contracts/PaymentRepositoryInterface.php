<?php

namespace App\Repositories\Contracts;

use App\Models\Payment;
use Illuminate\Support\Collection;

interface PaymentRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Payment>}
     */
    public function paginateForDataTable(array $params): array;

    public function findById(int $id): ?Payment;

    public function findByIdForUpdate(int $id): ?Payment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Payment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Payment $payment, array $data): Payment;

    public function delete(Payment $payment): void;
}
