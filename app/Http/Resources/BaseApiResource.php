<?php

namespace App\Http\Resources;

use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class BaseApiResource extends JsonResource
{
    /**
     * Add standardized metadata to single resource responses.
     *
     * @return array<string, mixed>
     */
    public function with(Request $request): array
    {
        return [
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * Format a DateTime instance uniformly to ISO-8601.
     */
    protected function formatDateTime(?DateTimeInterface $dateTime): ?string
    {
        return $dateTime?->format(DateTimeInterface::ATOM);
    }

    /**
     * Build a standardized standalone JSON success response (e.g. logout, token responses).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta
     */
    public static function messageResponse(
        string $message,
        array $data = [],
        int $status = 200,
        array $meta = [],
    ): JsonResponse {
        $payload = [
            'message' => $message,
        ];

        if (! empty($data)) {
            $payload['data'] = $data;
        }

        $payload['meta'] = array_merge([
            'timestamp' => now()->toIso8601String(),
        ], $meta);

        return response()->json($payload, $status);
    }
}
