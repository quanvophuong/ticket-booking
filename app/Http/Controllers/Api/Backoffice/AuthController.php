<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Auth\BackofficeLoginRequest;
use App\Http\Resources\Backoffice\AdminResource;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly BackofficeAuthServiceInterface $backofficeAuthService,
    ) {}

    public function login(BackofficeLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->backofficeAuthService->login(
            (string) data_get($validated, 'email', ''),
            (string) data_get($validated, 'password', ''),
        );

        $admin = data_get($result, 'admin');
        $expiresAt = data_get($result, 'expires_at');

        return BaseApiResource::messageResponse(
            message: 'Backoffice authenticated successfully.',
            data: [
                'admin' => ! empty($admin) ? (new AdminResource($admin))->resolve($request) : null,
                'access_token' => data_get($result, 'token'),
                'token_type' => 'Bearer',
                'expires_in' => (int) data_get($result, 'expires_in', 28800),
                'expires_at' => $expiresAt instanceof DateTimeInterface
                    ? $expiresAt->format(DateTimeInterface::ATOM)
                    : null,
            ],
            status: 200,
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $this->backofficeAuthService->logout($request->user());

        return BaseApiResource::messageResponse(
            message: 'Backoffice logged out successfully.',
        );
    }

    public function me(Request $request): AdminResource
    {
        $admin = $this->backofficeAuthService->getProfile($request->user());

        return new AdminResource($admin);
    }
}
