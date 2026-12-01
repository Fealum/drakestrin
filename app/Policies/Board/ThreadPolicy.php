<?php

namespace App\Policies\Board;

use App\Models\Board\Thread;
use App\Models\User;
use App\Services\PermissionService;

class ThreadPolicy
{
    public function __construct(private PermissionService $permissions) {}

    public function view(?User $user, Thread $thread): bool
    {
        return $user ? $this->permissions->allows('show', $thread, $user)
            : $this->permissions->checkAsGuest('show', $thread) > 0;
    }

    public function create(User $user): bool
    {
        return $this->permissions->allows('createthread', user: $user);
    }

    public function update(User $user, Thread $thread): bool
    {
        return $this->permissions->allowsOwn('editthread', $thread, $thread->firstPost?->user_id, $user);
    }

    public function delete(User $user, Thread $thread): bool
    {
        return ! $thread->posts()->whereHas('transfers')->exists()
            && $this->permissions->allowsOwn('deletethread', $thread, $thread->firstPost?->user_id, $user);
    }

    public function markAsImportant(User $user, Thread $thread): bool
    {
        if (! $this->permissions->hasPermit('markasimportant')) {
            return true;
        }

        return $this->permissions->allows('markasimportant', $thread, $user);
    }

    public function setScene(User $user, Thread $thread): bool
    {
        return $this->permissions->allows('setthreadscene', $thread, $user);
    }

    public function endScene(User $user, Thread $thread): bool
    {
        return $this->permissions->allows('endthreadscene', $thread, $user);
    }
}
