<?php

namespace Database\Factories;

use App\Models\AdminNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AdminNote>
 */
class AdminNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'body' => fake()->paragraph(),
            'visibility' => AdminNote::VISIBILITY_PERSONAL,
            'source' => 'web',
        ];
    }

    public function personal(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => AdminNote::VISIBILITY_PERSONAL,
        ]);
    }

    public function shared(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => AdminNote::VISIBILITY_SHARED,
        ]);
    }

    public function fromTelegram(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => 'telegram',
        ]);
    }
}
