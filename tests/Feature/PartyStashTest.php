<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests cannot open events and are sent to login from an invite', function () {
    $event = Event::factory()->create();

    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->get(route('events.join', $event->invite_token))
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe(route('events.join', $event->invite_token));

    $this->get('/join/missing-token')->assertNotFound();
});

test('creating an event adds the owner and an invite token', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('events.store'), [
        'name' => 'Сочи',
        'description' => 'Море',
    ])->assertRedirect();

    $event = Event::query()->first();

    expect($event)->not->toBeNull()
        ->and($event->owner_id)->toBe($user->id)
        ->and($event->invite_token)->not->toBeEmpty()
        ->and($event->members()->whereKey($user->id)->exists())->toBeTrue();
});

test('invite link adds a friend and a new token invalidates the old one', function () {
    $owner = User::factory()->create();
    $friend = User::factory()->create();
    $event = Event::factory()->create(['owner_id' => $owner->id]);
    $oldToken = $event->invite_token;

    $this->actingAs($friend)
        ->get(route('events.join', $oldToken))
        ->assertRedirect(route('events.show', $event));

    expect($event->members()->whereKey($friend->id)->exists())->toBeTrue();

    $this->actingAs($friend)
        ->get(route('events.join', $oldToken))
        ->assertRedirect(route('events.show', $event));

    expect($event->members()->count())->toBe(2);

    $this->actingAs($friend)
        ->post(route('events.invite.rotate', $event))
        ->assertForbidden();

    $this->actingAs($owner)
        ->post(route('events.invite.rotate', $event))
        ->assertRedirect();

    $event->refresh();

    expect($event->invite_token)->not->toBe($oldToken);

    $this->actingAs(User::factory()->create())
        ->get(route('events.join', $oldToken))
        ->assertNotFound();
});

test('a stranger cannot open an event', function () {
    $event = Event::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->get(route('events.show', $event))
        ->assertForbidden();
});

test('checks in two currencies produce two separate debts', function () {
    $owner = User::factory()->create(['name' => 'Алиса']);
    $friend = User::factory()->create(['name' => 'Боб']);
    $event = Event::factory()->create(['owner_id' => $owner->id]);
    $event->members()->attach($friend->id, ['joined_at' => now()]);

    $this->actingAs($owner)->post(route('events.checks.store', $event), [
        'title' => 'Ужин',
        'description' => 'На всех',
        'amount' => '20,00',
        'currency' => 'RUB',
        'payer_id' => $owner->id,
        'participants' => [
            ['id' => $owner->id, 'headcount' => 1],
            ['id' => $friend->id, 'headcount' => 1],
        ],
    ])->assertRedirect();

    $this->actingAs($friend)->post(route('events.checks.store', $event), [
        'title' => 'Такси',
        'description' => null,
        'amount' => '60.00',
        'currency' => 'USD',
        'payer_id' => $friend->id,
        'participants' => [
            ['id' => $owner->id, 'headcount' => 1],
            ['id' => $friend->id, 'headcount' => 1],
        ],
    ])->assertRedirect();

    expect($event->checks()->where('currency', 'RUB')->value('amount'))->toBe(2000);

    $this->actingAs($owner)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/Show')
            ->has('settlement.transfers', 2)
            ->where('settlement.transfers.0.currency', 'RUB')
            ->where('settlement.transfers.0.amount', 1000)
            ->where('settlement.transfers.0.from_id', $friend->id)
            ->where('settlement.transfers.0.to_id', $owner->id)
            ->where('settlement.transfers.1.currency', 'USD')
            ->where('settlement.transfers.1.amount', 3000)
            ->where('settlement.transfers.1.from_id', $owner->id)
            ->where('settlement.transfers.1.to_id', $friend->id)
        );
});

test('a member without checks can be removed and a member on a check cannot', function () {
    $owner = User::factory()->create();
    $friend = User::factory()->create();
    $event = Event::factory()->create(['owner_id' => $owner->id]);
    $event->members()->attach($friend->id, ['joined_at' => now()]);

    $this->actingAs($owner)
        ->delete(route('events.members.destroy', [$event, $friend]))
        ->assertRedirect();

    expect($event->members()->whereKey($friend->id)->exists())->toBeFalse();

    $event->members()->attach($friend->id, ['joined_at' => now()]);

    $this->actingAs($owner)->post(route('events.checks.store', $event), [
        'title' => 'Кофе',
        'amount' => '10.00',
        'currency' => 'EUR',
        'payer_id' => $owner->id,
        'participants' => [
            ['id' => $owner->id, 'headcount' => 1],
            ['id' => $friend->id, 'headcount' => 1],
        ],
    ])->assertRedirect();

    $this->actingAs($owner)
        ->delete(route('events.members.destroy', [$event, $friend]))
        ->assertForbidden();
});

test('a participant counted as two owes two shares', function () {
    $owner = User::factory()->create(['name' => 'Алиса']);
    $friend = User::factory()->create(['name' => 'Боб']);
    $event = Event::factory()->create(['owner_id' => $owner->id]);
    $event->members()->attach($friend->id, ['joined_at' => now()]);

    $this->actingAs($owner)->post(route('events.checks.store', $event), [
        'title' => 'Ужин',
        'amount' => '30.00',
        'currency' => 'RUB',
        'payer_id' => $owner->id,
        'participants' => [
            ['id' => $owner->id, 'headcount' => 1],
            ['id' => $friend->id, 'headcount' => 2],
        ],
    ])->assertRedirect();

    $this->actingAs($owner)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('checks.0.participants.1.headcount', 2)
            ->where('settlement.transfers.0.from_id', $friend->id)
            ->where('settlement.transfers.0.to_id', $owner->id)
            ->where('settlement.transfers.0.amount', 2000)
        );
});
