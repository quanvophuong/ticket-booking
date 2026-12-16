<?php

namespace App\Services\Contracts;

use App\Models\Payment;
use Illuminate\Support\Collection;

interface BackofficePaymentServiceInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Payment>}
     */
    public function listPaymentsForDataTable(array $params): array;

    public function getPaymentById(int $id): Payment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPayment(array $data): Payment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePayment(int $id, array $data): Payment;

    public function deletePayment(int $id): void;
}
