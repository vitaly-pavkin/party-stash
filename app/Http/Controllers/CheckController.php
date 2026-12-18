<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCheckRequest;
use App\Http\Requests\UpdateCheckRequest;
use App\Models\Check;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CheckController extends Controller
{
    public function store(StoreCheckRequest $request, Event $event): RedirectResponse
    {
        $check = $event->checks()->create([
            'payer_id' => $request->integer('payer_id'),
            'created_by' => $request->user()->id,
            'title' => $request->string('title')->toString(),
            'description' => $request->validated('description'),
            'amount' => $request->amountCents(),
            'currency' => $request->string('currency')->toString(),
        ]);

        $check->participants()->sync($request->participantSync());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Чек добавлен.']);

        return back();
    }

    public function update(UpdateCheckRequest $request, Event $event, Check $check): RedirectResponse
    {
        $check->update([
            'payer_id' => $request->integer('payer_id'),
            'title' => $request->string('title')->toString(),
            'description' => $request->validated('description'),
            'amount' => $request->amountCents(),
            'currency' => $request->string('currency')->toString(),
        ]);

        $check->participants()->sync($request->participantSync());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Чек обновлён.']);

        return back();
    }

    public function destroy(Event $event, Check $check): RedirectResponse
    {
        abort_unless($check->event_id === $event->id, 404);

        $this->authorize('delete', $check);

        $check->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Чек удалён.']);

        return back();
    }
}
