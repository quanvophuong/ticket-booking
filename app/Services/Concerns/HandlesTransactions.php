<?php

namespace App\Services\Concerns;

use App\Exceptions\ApiProblemException;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

trait HandlesTransactions
{
    /**
     * Execute a write operation inside an explicit database transaction
     * with guaranteed rollback, lock-conflict translation, and structured logging.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @param  array<string, mixed>  $context
     * @return TReturn
     */
    protected function executeInTransaction(
        Closure $callback,
        string $operation,
        array $context = [],
    ): mixed {
        $startingLevel = DB::transactionLevel();
        DB::beginTransaction();

        try {
            $result = $callback();
            DB::commit();

            return $result;
        } catch (ApiProblemException|ModelNotFoundException $e) {
            $this->safeRollBack($startingLevel);

            Log::notice("Transaction rolled back due to domain validation [{$operation}].", array_merge($context, [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]));

            throw $e;
        } catch (QueryException $e) {
            $this->safeRollBack($startingLevel);

            $sqlState = (string) data_get($e->errorInfo, 0, '');
            $driverCode = (int) data_get($e->errorInfo, 1, 0);

            Log::error("Database query error triggered transaction rollback [{$operation}].", array_merge($context, [
                'sql_state' => $sqlState,
                'driver_code' => $driverCode,
                'message' => $e->getMessage(),
            ]));

            // MySQL Deadlock (1213 / SQLSTATE 40001) hoặc Lock Wait Timeout (1205)
            if ($sqlState === '40001' || in_array($driverCode, [1205, 1213], true)) {
                throw new ApiProblemException(
                    detail: 'High concurrency conflict detected while processing your request. All changes were rolled back; please retry.',
                    status: 409,
                    title: 'Concurrency Conflict',
                    type: 'concurrency-conflict',
                    errorCode: 'TRANSACTION_LOCK_CONFLICT',
                );
            }

            throw $e;
        } catch (Throwable $e) {
            $this->safeRollBack($startingLevel);

            Log::error("Unexpected error triggered transaction rollback [{$operation}].", array_merge($context, [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]));

            throw $e;
        }
    }

    protected function safeRollBack(int $toLevel = 0): void
    {
        if (DB::transactionLevel() > $toLevel) {
            DB::rollBack($toLevel);
        }
    }
}
