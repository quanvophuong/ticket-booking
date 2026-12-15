<?php

namespace App\Services\Contracts;

use App\Models\User;
use DateTimeInterface;

interface AuthServiceInterface
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @return array{user: User, token: string, expires_at: DateTimeInterface, expires_in: int}
     */
    public function register(array $data): array;

    /**
     * @return array{user: User, token: string, expires_at: DateTimeInterface, expires_in: int}
     */
    public function login(string $email, string $password): array;

    public function logout(User $user): void;
}
