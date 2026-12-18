<?php

namespace App\Policies;

use App\Models\Check;
use App\Models\Event;
use App\Models\User;

class CheckPolicy
{
    public function view(User $user, Check $check): bool
    {
        return $check->event->members()->whereKey($user->id)->exists();
    }

    public function create(User $user, Event $event): bool
    {
        return $event->members()->whereKey($user->id)->exists();
    }

    public function update(User $user, Check $check): bool
    {
        return $user->id === $check->created_by || $user->id === $check->event->owner_id;
    }

    public function delete(User $user, Check $check): bool
    {
        return $this->update($user, $check);
    }
}
