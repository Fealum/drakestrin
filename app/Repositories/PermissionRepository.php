<?php

namespace App\Repositories;

use App\Models\Access\Permission;
use App\Models\Access\Permit;
use App\Models\User;
use App\Support\PermissionEntityType;
use Illuminate\Support\Facades\Cache;

class PermissionRepository
{
    private array $permissions = [];
    private array $permissionDepth = [];
    private array $permits = [];

    public function forUserId(?int $userId): array
    {
        $permissionCacheKey = 'user_permissions:' . ($userId ?? 'global');
        $permitCacheKey = 'user_permits:' . ($userId ?? 'global');

        $permissions = Cache::get($permissionCacheKey);
        $permits = Cache::get($permitCacheKey);
        if ($permissions === null || $permits === null) {
            $this->permissions = $this->permissionDepth = $this->permits = [];
            $this->calculateUserPermissions($userId);
            Cache::put($permissionCacheKey, $permissions = $this->permissions, now()->addDay());
            Cache::put($permitCacheKey, $permits = $this->permits, now()->addDay());
        }

        return [$permissions, $permits];
    }

    private function calculateUserPermissions(?int $userId): void
    {
        $permits = Permit::all();
        foreach ($permits as $permit) {
            $this->permits[$permit->name] = $permit->standard;
        }
        $globalPermissions = Permission::with('permit')->where('recipient_type', PermissionEntityType::USER->value)->where('recipient_id', 0)->get();
        if (count($globalPermissions) > 0) {
            foreach ($globalPermissions as $p) {
                $this->permissions[$p->subject_type][$p->subject_id][$p->permit->name] = $p->value;
            }
        }
        if ($userId) {
            $user = User::with(['groups.permissions.permit', 'permissions.permit'])->find($userId);
            if ($user?->groups->isNotEmpty()) {
                foreach ($user->groups as $group) {
                    $this->fetchGroupPermissions($group);
                }
            }
            $this->setPermissions($user?->permissions ?? []);
        }
    }

    private function fetchGroupPermissions($group, $depth = 2)
    {
        $group->loadMissing(['parent', 'permissions.permit']);
        if (is_object($group->parent)) {
            $this->fetchGroupPermissions($group->parent, $depth + 1);
        }
        $this->setPermissions($group->permissions, $depth);
    }

    private function setPermissions($permissions, $depth = 1)
    {
        if (count($permissions) > 0) {
            foreach ($permissions as $p) {
                if (!$p->subject_id)
                    $this->permits[$p->permit->name] = $p->value;
                elseif (!isset($this->permissionDepth[$p->subject_type][$p->subject_id][$p->permit->name]) || $depth < $this->permissionDepth[$p->subject_type][$p->subject_id][$p->permit->name]) {
                    $this->permissions[$p->subject_type][$p->subject_id][$p->permit->name] = $p->value;
                    $this->permissionDepth[$p->subject_type][$p->subject_id][$p->permit->name] = $depth;
                }
            }
        }
    }
}
