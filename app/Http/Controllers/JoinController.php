<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class JoinController extends Controller
{
    public function __invoke(Request $request, string $token): RedirectResponse
    {
        $event = Event::query()->where('invite_token', $token)->firstOrFail();

        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        $alreadyMember = $event->members()->whereKey($user->id)->exists();

        if (! $alreadyMember) {
            $event->members()->attach($user->id, ['joined_at' => now()]);
        }

        return to_route('events.show', $event);
    }
}
