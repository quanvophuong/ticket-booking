<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class ProblemDetailsRenderer
{
    private const BASE_TYPE_URI = 'https://ticketbooking.local/problems';

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        [$status, $typeSlug, $title, $detail, $extensions] = self::resolveProblem($e);

        $type = str_starts_with($typeSlug, 'http://') || str_starts_with($typeSlug, 'https://')
            ? $typeSlug
            : self::BASE_TYPE_URI.'/'.$typeSlug;

        $payload = array_merge([
            'type' => $type,
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getRequestUri(),
        ], $extensions);

        if (config('app.debug') && $status >= 500) {
            $payload['debug'] = [
                'exception' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
        }

        // Giữ nguyên các HTTP headers của exception (vd: Retry-After, X-RateLimit-Limit, X-RateLimit-Remaining)
        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];
        if ($e instanceof LockTimeoutException) {
            $headers['Retry-After'] = '2';
        }
        $headers['Content-Type'] = 'application/problem+json';

        return response()->json(
            data: $payload,
            status: $status,
            headers: $headers,
        );
    }

    /**
     * @return array{0: int, 1: string, 2: string, 3: string, 4: array<string, mixed>}
     */
    private static function resolveProblem(Throwable $e): array
    {
        if ($e instanceof ApiProblemException) {
            $extensions = $e->getExtensions();
            if (! blank($e->getErrorCode())) {
                $extensions['error_code'] = $e->getErrorCode();
            }

            return [
                $e->getStatus(),
                $e->getType(),
                $e->getTitle(),
                $e->getMessage(),
                $extensions,
            ];
        }

        if ($e instanceof ValidationException) {
            return [
                $e->status,
                'validation-error',
                'Validation Error',
                'One or more fields failed validation.',
                ['errors' => $e->errors()],
            ];
        }

        if ($e instanceof AuthenticationException) {
            return [
                401,
                'unauthenticated',
                'Unauthenticated',
                ! blank($e->getMessage()) ? $e->getMessage() : 'Authentication is required to access this resource.',
                [],
            ];
        }

        if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
            return [
                403,
                'forbidden',
                'Forbidden',
                ! blank($e->getMessage()) ? $e->getMessage() : 'You do not have permission to perform this action.',
                [],
            ];
        }

        if ($e instanceof LockTimeoutException) {
            return [
                503,
                'lock-timeout',
                'Service Busy',
                'The system is experiencing high concurrency. Please retry shortly.',
                ['error_code' => 'LOCK_TIMEOUT'],
            ];
        }

        if ($e instanceof ModelNotFoundException) {
            $modelName = class_basename($e->getModel());

            return [
                404,
                'resource-not-found',
                'Resource Not Found',
                "The requested {$modelName} resource could not be found.",
                [],
            ];
        }

        if ($e instanceof NotFoundHttpException) {
            return [
                404,
                'not-found',
                'Not Found',
                ! blank($e->getMessage()) ? $e->getMessage() : 'The requested endpoint or resource does not exist.',
                [],
            ];
        }

        if ($e instanceof MethodNotAllowedHttpException) {
            return [
                405,
                'method-not-allowed',
                'Method Not Allowed',
                ! blank($e->getMessage()) ? $e->getMessage() : 'The HTTP method is not supported for this endpoint.',
                [],
            ];
        }

        if ($e instanceof TooManyRequestsHttpException || $e instanceof ThrottleRequestsException) {
            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];
            $retryAfterRaw = data_get($headers, 'Retry-After');
            $retryAfter = ! blank($retryAfterRaw) ? (int) $retryAfterRaw : null;

            $extensions = [
                'error_code' => 'RATE_LIMIT_EXCEEDED',
            ];
            if (! blank($retryAfter)) {
                $extensions['retry_after'] = $retryAfter;
            }

            return [
                429,
                'too-many-requests',
                'Too Many Requests',
                ! blank($retryAfter)
                    ? "Rate limit exceeded. Please retry after {$retryAfter} seconds."
                    : 'Rate limit exceeded. Please try again later.',
                $extensions,
            ];
        }

        if ($e instanceof UnauthorizedException) {
            $extensions = [
                'error_code' => 'INSUFFICIENT_PERMISSION',
            ];
            $requiredPermissions = $e->getRequiredPermissions();
            if (! empty($requiredPermissions)) {
                $extensions['required_permissions'] = $requiredPermissions;
            }

            return [
                403,
                'insufficient-permission',
                'Forbidden',
                ! blank($e->getMessage())
                    ? $e->getMessage()
                    : 'You do not have the required permission to perform this action.',
                $extensions,
            ];
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return [
                $status,
                'http-error',
                (string) data_get(JsonResponse::$statusTexts, $status, 'HTTP Error'),
                ! blank($e->getMessage()) ? $e->getMessage() : 'An HTTP error occurred while processing the request.',
                [],
            ];
        }

        return [
            500,
            'internal-server-error',
            'Internal Server Error',
            config('app.debug')
                ? $e->getMessage()
                : 'An unexpected error occurred. Please try again later.',
            [],
        ];
    }
}
