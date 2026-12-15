<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\BaseApiResource;
use App\Http\Resources\UserResource;
use App\Services\Contracts\AuthServiceInterface;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthServiceInterface $authService,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register($request->validated());

        return BaseApiResource::messageResponse(
            message: 'User registered successfully.',
            data: $this->formatAuthPayload($result, $request),
            status: 201,
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->authService->login(
            (string) data_get($validated, 'email', ''),
            (string) data_get($validated, 'password', ''),
        );

        return BaseApiResource::messageResponse(
            message: 'Authenticated successfully.',
            data: $this->formatAuthPayload($result, $request),
            status: 200,
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return BaseApiResource::messageResponse(
            message: 'Logged out successfully.',
        );
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function formatAuthPayload(array $result, Request $request): array
    {
        $user = data_get($result, 'user');
        $expiresAt = data_get($result, 'expires_at');

        return [
            'user' => ! empty($user) ? (new UserResource($user))->resolve($request) : null,
            'access_token' => data_get($result, 'token'),
            'token_type' => 'Bearer',
            'expires_in' => (int) data_get($result, 'expires_in', 28800),
            'expires_at' => $expiresAt instanceof DateTimeInterface
                ? $expiresAt->format(DateTimeInterface::ATOM)
                : null,
        ];
    }
}
