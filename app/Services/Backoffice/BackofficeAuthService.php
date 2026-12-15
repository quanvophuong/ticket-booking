<?php

namespace App\Services\Backoffice;

use App\Exceptions\ApiProblemException;
use App\Models\Admin;
use App\Repositories\Contracts\AdminRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class BackofficeAuthService implements BackofficeAuthServiceInterface
{
    use HandlesTransactions;

    private const DEFAULT_EXPIRATION_MINUTES = 480; // 8 hours

    public function __construct(
        private readonly AdminRepositoryInterface $adminRepository,
    ) {}

    public function login(string $email, string $password): array
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (empty($admin) || ! Hash::check($password, (string) data_get($admin, 'password', ''))) {
            throw new ApiProblemException(
                detail: 'The provided administrator credentials are incorrect.',
                status: 401,
                title: 'Invalid Credentials',
                type: 'invalid-credentials',
                errorCode: 'INVALID_CREDENTIALS',
            );
        }

        if (! (bool) data_get($admin, 'is_active', false)) {
            throw new ApiProblemException(
                detail: 'Your administrator account is currently inactive.',
                status: 403,
                title: 'Admin Account Inactive',
                type: 'admin-inactive',
                errorCode: 'ADMIN_INACTIVE',
            );
        }

        return $this->executeInTransaction(
            callback: function () use ($admin): array {
                $updatedAdmin = $this->adminRepository->touchLastLogin($admin);

                $configuredMinutes = (int) config('sanctum.expiration', self::DEFAULT_EXPIRATION_MINUTES);
                $expirationMinutes = $configuredMinutes > 0 ? $configuredMinutes : self::DEFAULT_EXPIRATION_MINUTES;
                $expiresAt = now()->addMinutes($expirationMinutes);

                $token = $updatedAdmin->createToken(
                    name: 'backoffice-api-token',
                    abilities: ['backoffice'],
                    expiresAt: $expiresAt,
                )->plainTextToken;

                return [
                    'admin' => $updatedAdmin,
                    'token' => $token,
                    'expires_at' => $expiresAt,
                    'expires_in' => $expirationMinutes * 60,
                ];
            },
            operation: 'backoffice.auth.login',
            context: ['admin_id' => $admin->id, 'email' => $email],
        );
    }

    public function logout(Admin $admin): void
    {
        $currentToken = $admin->currentAccessToken();

        if ($currentToken instanceof PersonalAccessToken) {
            $currentToken->delete();
        }
    }

    public function getProfile(Admin $admin): Admin
    {
        return $admin->loadMissing(['roles.permissions', 'permissions']);
    }
}
