<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'invite_token' => Str::random(40),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Event $event): void {
            $event->members()->syncWithoutDetaching([
                $event->owner_id => ['joined_at' => now()],
            ]);
        });
    }
}
