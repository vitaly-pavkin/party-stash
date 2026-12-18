<?php

namespace Database\Factories;

use App\Models\Check;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Check>
 */
class CheckFactory extends Factory
{
    protected $model = Check::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'payer_id' => User::factory(),
            'created_by' => User::factory(),
            'title' => fake()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'amount' => fake()->numberBetween(100, 100000),
            'currency' => 'RUB',
        ];
    }
}
