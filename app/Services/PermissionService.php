<?php

namespace App\Services;

use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\Board\Thread;
use App\Models\User;
use App\Models\Territory\Location;
use App\Repositories\PermissionRepository;
use App\Support\PermissionEntityType;
use Illuminate\Database\Eloquent\Model;

class PermissionService
{
    private ?array $permissions = null;
    private ?array $permits = null;
    private ?int $loadedUserId = null;

    public function __construct(private PermissionRepository $repository) {}

    public function loadForUser(?int $userId): array
    {
        [$this->permissions, $this->permits] = $data = $this->repository->forUserId($userId);
        $this->loadedUserId = $userId;

        return $data;
    }

    public function check(string $action, ?Model $object = null, ?User $user = null): int
    {
        return $this->checkForUser($action, $object, $user?->id ?? auth()->id());
    }

    public function checkAsGuest(string $action, ?Model $object = null): int
    {
        return $this->checkForUser($action, $object, null);
    }

    private function checkForUser(string $action, ?Model $object, ?int $userId): int
    {
        $action = strtolower($action);
        if ($this->permits === null || $this->loadedUserId !== $userId) {
            $this->loadForUser($userId);
        }

        if ($object === null) {
            return (int) ($this->permits[$action] ?? 0);
        }

        return $this->resolveObjectPermission($action, $object);
    }

    public function allows(string $action, ?Model $object = null, ?User $user = null): bool
    {
        return $this->check($action, $object, $user) > 0;
    }

    public function allowsOwn(string $action, Model $object, ?int $ownerId, User $user): bool
    {
        $value = $this->check($action, $object, $user);

        return $value === 2 || ($value === 1 && $ownerId === $user->id);
    }

    public function hasPermit(string $action): bool
    {
        $userId = auth()->id();
        if ($this->permits === null || $this->loadedUserId !== $userId) {
            $this->loadForUser($userId);
        }

        return array_key_exists(strtolower($action), $this->permits);
    }

    private function resolveObjectPermission(string $action, Model $object): int
    {
        $type = $this->entityTypeFor($object);

        if ($type !== null && isset($this->permissions[$type->value][$object->id][$action])) {
            return (int) $this->permissions[$type->value][$object->id][$action];
        }

        $parent = $this->permissionParent($object);

        if ($parent) {
            return $this->resolveObjectPermission($action, $parent);
        }

        return (int) ($this->permits[$action] ?? 0);
    }

    private function entityTypeFor(Model $object): ?PermissionEntityType
    {
        return PermissionEntityType::fromModel($object);
    }

    private function permissionParent(Model $object): ?Model
    {
        return match (true) {
            $object instanceof Post => $object->thread,
            $object instanceof Thread => $object->board,
            $object instanceof Board => $object->parent_id ? $object->parent : null,
            $object instanceof Location => $object->parent,
            default => null,
        };
    }
}
