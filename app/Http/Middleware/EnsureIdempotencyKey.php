<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiProblemException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotencyKey
{
    private const CACHE_TTL_SECONDS = 86400;

    private const LOCK_TTL_SECONDS = 15;

    private const MAX_KEY_LENGTH = 100;

    /**
     * Handle an incoming request with Idempotency-Key deduplication and payload fingerprint check.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $headerKey = trim((string) $request->header('Idempotency-Key', ''));
        $bodyKey = trim((string) data_get($request->all(), 'idempotency_key', ''));
        $idempotencyKey = ! blank($headerKey) ? $headerKey : $bodyKey;

        if (blank($idempotencyKey)) {
            return $next($request);
        }

        if (mb_strlen($idempotencyKey) > self::MAX_KEY_LENGTH) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['The idempotency key field must not be greater than 100 characters.'],
            ]);
        }

        $actorId = (string) data_get($request->user(), 'id', $request->ip());
        $cacheKey = 'idempotency:'.md5($request->method().'|'.$request->path().'|'.$actorId.'|'.$idempotencyKey);
        $requestHash = $this->computePayloadFingerprint($request->all());

        $cached = Cache::get($cacheKey);
        if (! empty($cached) && is_array($cached)) {
            return $this->replayCachedResponse($cached, $requestHash);
        }

        $lock = Cache::lock("lock:{$cacheKey}", self::LOCK_TTL_SECONDS);

        if (! $lock->get()) {
            throw new ApiProblemException(
                detail: 'A request with this Idempotency-Key is currently being processed.',
                status: 409,
                title: 'Idempotency Key In Flight',
                type: 'idempotency-in-flight',
                errorCode: 'IDEMPOTENCY_IN_FLIGHT',
            );
        }

        try {
            $cachedInsideLock = Cache::get($cacheKey);
            if (! empty($cachedInsideLock) && is_array($cachedInsideLock)) {
                return $this->replayCachedResponse($cachedInsideLock, $requestHash);
            }

            $response = $next($request);
            $statusCode = $response->getStatusCode();

            if ($statusCode >= 200 && $statusCode < 300) {
                $decoded = json_decode((string) $response->getContent(), true);
                if (is_array($decoded)) {
                    Cache::put($cacheKey, [
                        'status' => $statusCode,
                        'body' => $decoded,
                        'request_hash' => $requestHash,
                    ], self::CACHE_TTL_SECONDS);
                }
            }

            $response->headers->set('X-Idempotent-Replayed', 'false');

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $cached
     */
    private function replayCachedResponse(array $cached, string $requestHash): Response
    {
        $cachedHash = (string) data_get($cached, 'request_hash', '');
        if (! blank($cachedHash) && ! hash_equals($cachedHash, $requestHash)) {
            throw new ApiProblemException(
                detail: 'This Idempotency-Key has already been used with a different request payload.',
                status: 409,
                title: 'Idempotency Payload Mismatch',
                type: 'idempotency-payload-mismatch',
                errorCode: 'IDEMPOTENCY_PAYLOAD_MISMATCH',
            );
        }

        return response()
            ->json((array) data_get($cached, 'body', []), (int) data_get($cached, 'status', 200))
            ->header('X-Idempotent-Replayed', 'true');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function computePayloadFingerprint(array $payload): string
    {
        unset($payload['idempotency_key']);
        $normalized = $this->sortRecursive($payload);

        return hash('sha256', (string) json_encode($normalized));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sortRecursive(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(
                fn (mixed $item): mixed => is_array($item) ? $this->sortRecursive($item) : $item,
                $data,
            );
        }

        ksort($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }
}
