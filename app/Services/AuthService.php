<?php

namespace App\Services;

use App\Exceptions\ApiProblemException;
use App\Models\User;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\AuthServiceInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\Hash;

class AuthService implements AuthServiceInterface
{
    use HandlesTransactions;

    private const DEFAULT_EXPIRATION_MINUTES = 480; // 8 hours

    public function register(array $data): array
    {
        return $this->executeInTransaction(
            callback: function () use ($data): array {
                $user = User::query()->create([
                    'name' => data_get($data, 'name'),
                    'email' => data_get($data, 'email'),
                    'role' => User::ROLE_CUSTOMER,
                    'password' => data_get($data, 'password'),
                ]);

                return $this->issueAccessToken($user);
            },
            operation: 'auth.register',
            context: ['email' => data_get($data, 'email')],
        );
    }

    public function login(string $email, string $password): array
    {
        $user = User::query()->where('email', $email)->first();

        if (empty($user) || ! Hash::check($password, (string) data_get($user, 'password', ''))) {
            throw new ApiProblemException(
                detail: 'The provided credentials are incorrect.',
                status: 401,
                title: 'Invalid Credentials',
                type: 'invalid-credentials',
                errorCode: 'INVALID_CREDENTIALS',
            );
        }

        return $this->issueAccessToken($user);
    }

    public function logout(User $user): void
    {
        $currentToken = $user->currentAccessToken();

        if (! empty($currentToken)) {
            $currentToken->delete();
        }
    }

    /**
     * @return array{user: User, token: string, expires_at: DateTimeInterface, expires_in: int}
     */
    private function issueAccessToken(User $user): array
    {
        $configuredMinutes = (int) config('sanctum.expiration', self::DEFAULT_EXPIRATION_MINUTES);
        $expirationMinutes = $configuredMinutes > 0 ? $configuredMinutes : self::DEFAULT_EXPIRATION_MINUTES;
        $expiresAt = now()->addMinutes($expirationMinutes);

        $token = $user->createToken(
            name: 'api-token',
            abilities: [(string) data_get($user, 'role', User::ROLE_CUSTOMER)],
            expiresAt: $expiresAt,
        )->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'expires_at' => $expiresAt,
            'expires_in' => $expirationMinutes * 60,
        ];
    }
}
