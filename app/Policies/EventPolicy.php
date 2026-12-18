<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        return $event->members()->whereKey($user->id)->exists();
    }

    public function update(User $user, Event $event): bool
    {
        return $user->id === $event->owner_id;
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->id === $event->owner_id;
    }

    public function rotateInvite(User $user, Event $event): bool
    {
        return $user->id === $event->owner_id;
    }

    public function removeMember(User $user, Event $event, User $member): bool
    {
        if ($member->id === $event->owner_id) {
            return false;
        }

        $isOwner = $user->id === $event->owner_id;
        $isSelf = $user->id === $member->id;

        if (! $isOwner && ! $isSelf) {
            return false;
        }

        if (! $event->members()->whereKey($member->id)->exists()) {
            return false;
        }

        return ! $event->memberHasChecks($member);
    }
}
