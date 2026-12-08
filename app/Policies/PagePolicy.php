<?php

namespace App\Policies;

use App\Models\Library\Page;
use App\Models\User;
use App\Services\PermissionService;

class PagePolicy
{
    public function __construct(private PermissionService $permissions) {}

    public function view(?User $user, Page $page): bool
    {
        return $user === null
            ? $this->permissions->checkAsGuest('show', $page) > 0
            : $this->permissions->allows('show', $page, $user);
    }

    public function create(User $user): bool
    {
        return $this->permissions->allows('createEncyclopedia', user: $user);
    }

    public function update(User $user, Page $page): bool
    {
        return $this->permissions->allowsOwn('editEncyclopedia', $page, $page->user_id, $user);
    }

    public function delete(User $user, Page $page): bool
    {
        return $this->permissions->allowsOwn('deleteEncyclopedia', $page, $page->user_id, $user);
    }
}
