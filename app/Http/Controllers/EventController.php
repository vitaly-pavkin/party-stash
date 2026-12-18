<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Models\Event;
use App\Models\User;
use App\Services\SettlementCalculator;
use App\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $events = $user->events()
            ->withCount(['members', 'checks'])
            ->orderByDesc('events.created_at')
            ->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'description' => $event->description,
                'is_owner' => $event->owner_id === $user->id,
                'members_count' => $event->members_count,
                'checks_count' => $event->checks_count,
            ]);

        return Inertia::render('Dashboard', [
            'events' => $events,
        ]);
    }

    public function store(StoreEventRequest $request): RedirectResponse
    {
        $user = $request->user();

        $event = Event::query()->create([
            'owner_id' => $user->id,
            'name' => $request->string('name')->toString(),
            'description' => $request->validated('description'),
        ]);

        $event->members()->attach($user->id, ['joined_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Мероприятие создано.']);

        return to_route('events.show', $event);
    }

    public function show(Request $request, Event $event, SettlementCalculator $calculator): Response
    {
        $this->authorize('view', $event);

        $user = $request->user();

        $event->load([
            'members' => fn ($query) => $query->orderBy('name'),
            'checks' => fn ($query) => $query->latest(),
            'checks.payer:id,name',
            'checks.participants:id,name',
        ]);

        return Inertia::render('events/Show', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'description' => $event->description,
                'invite_url' => route('events.join', $event->invite_token),
                'is_owner' => $user->id === $event->owner_id,
                'members' => $event->members->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'is_owner' => $member->id === $event->owner_id,
                    'can_remove' => $user->can('removeMember', [$event, $member]),
                ])->values(),
            ],
            'checks' => $event->checks->map(fn ($check) => [
                'id' => $check->id,
                'title' => $check->title,
                'description' => $check->description,
                'amount' => $check->amount,
                'currency' => $check->currency,
                'payer' => [
                    'id' => $check->payer->id,
                    'name' => $check->payer->name,
                ],
                'participants' => $check->participants->map(fn (User $participant) => [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'headcount' => max(1, (int) ($participant->pivot->headcount ?? 1)),
                ])->values(),
                'created_at' => $check->created_at?->toIso8601String(),
                'can_update' => $user->can('update', $check),
                'can_delete' => $user->can('delete', $check),
            ])->values(),
            'settlement' => $calculator->forEvent($event),
            'currencies' => Currencies::options(),
        ]);
    }

    public function update(UpdateEventRequest $request, Event $event): RedirectResponse
    {
        $event->update([
            'name' => $request->string('name')->toString(),
            'description' => $request->validated('description'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Мероприятие обновлено.']);

        return back();
    }

    public function destroy(Event $event): RedirectResponse
    {
        $this->authorize('delete', $event);

        $event->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Мероприятие удалено.']);

        return to_route('dashboard');
    }

    public function rotateInvite(Event $event): RedirectResponse
    {
        $this->authorize('rotateInvite', $event);

        $event->update([
            'invite_token' => Str::random(40),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Старая ссылка больше не работает.']);

        return back();
    }

    public function removeMember(Request $request, Event $event, User $user): RedirectResponse
    {
        $this->authorize('removeMember', [$event, $user]);

        $leaving = $request->user()->is($user);

        $event->members()->detach($user->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $leaving ? 'Вы вышли из мероприятия.' : 'Участник удалён.',
        ]);

        return $leaving ? to_route('dashboard') : back();
    }
}
