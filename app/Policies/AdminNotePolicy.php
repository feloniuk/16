<?php

namespace App\Policies;

use App\Models\AdminNote;
use App\Models\User;

class AdminNotePolicy
{
    /**
     * Admins see their own and shared notes, directors see shared notes only.
     */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'director'], true);
    }

    public function view(User $user, AdminNote $adminNote): bool
    {
        if ($adminNote->visibility === AdminNote::VISIBILITY_SHARED) {
            return $this->viewAny($user);
        }

        return $this->isAuthor($user, $adminNote);
    }

    public function create(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function update(User $user, AdminNote $adminNote): bool
    {
        return $this->isAuthor($user, $adminNote);
    }

    public function delete(User $user, AdminNote $adminNote): bool
    {
        return $this->isAuthor($user, $adminNote);
    }

    private function isAuthor(User $user, AdminNote $adminNote): bool
    {
        return $user->role === 'admin' && (int) $adminNote->user_id === (int) $user->id;
    }
}
