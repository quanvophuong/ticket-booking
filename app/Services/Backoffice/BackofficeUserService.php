<?php

namespace App\Services\Backoffice;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficeUserServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class BackofficeUserService implements BackofficeUserServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function listUsersForDataTable(array $params): array
    {
        return $this->userRepository->paginateForDataTable($params);
    }

    public function getUserById(int $id): User
    {
        $user = $this->userRepository->findById($id);

        if (empty($user)) {
            throw (new ModelNotFoundException)->setModel(User::class, [$id]);
        }

        return $user;
    }

    public function createUser(array $data): User
    {
        return $this->executeInTransaction(
            callback: function () use ($data): User {
                $isVerified = (bool) data_get($data, 'is_verified', true);

                return $this->userRepository->create([
                    'name' => (string) data_get($data, 'name', ''),
                    'email' => (string) data_get($data, 'email', ''),
                    'role' => (string) data_get($data, 'role', User::ROLE_CUSTOMER),
                    'password' => (string) data_get($data, 'password', ''),
                    'email_verified_at' => $isVerified ? now() : null,
                ]);
            },
            operation: 'backoffice.users.create',
            context: ['email' => data_get($data, 'email')],
        );
    }

    public function updateUser(int $id, array $data): User
    {
        $user = $this->getUserById($id);

        return $this->executeInTransaction(
            callback: function () use ($user, $data): User {
                $payload = [
                    'name' => (string) data_get($data, 'name', $user->name),
                    'email' => (string) data_get($data, 'email', $user->email),
                    'role' => (string) data_get($data, 'role', $user->role),
                ];

                $password = (string) data_get($data, 'password', '');
                if (! blank($password)) {
                    $payload['password'] = $password;
                }

                if (array_key_exists('is_verified', $data)) {
                    $isVerified = (bool) data_get($data, 'is_verified', false);
                    $payload['email_verified_at'] = $isVerified
                        ? ($user->email_verified_at ?? now())
                        : null;
                }

                return $this->userRepository->update($user, $payload);
            },
            operation: 'backoffice.users.update',
            context: ['user_id' => $user->id],
        );
    }

    public function listUserOrdersForDataTable(int $userId, array $params): array
    {
        $this->getUserById($userId);

        return $this->userRepository->paginateOrdersForUser($userId, $params);
    }

    public function deleteUser(int $id): void
    {
        $user = $this->getUserById($id);

        $this->executeInTransaction(
            callback: function () use ($user): void {
                $user->tokens()->delete();
                $this->userRepository->delete($user);
            },
            operation: 'backoffice.users.delete',
            context: ['user_id' => $user->id],
        );
    }
}
