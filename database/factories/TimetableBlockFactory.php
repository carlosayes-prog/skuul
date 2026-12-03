<?php

namespace Database\Factories;

use App\Enums\TimetableBlockKind;
use App\Models\TimetableBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimetableBlock>
 */
class TimetableBlockFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Period '.$this->faker->unique()->numberBetween(1, 999),
            'kind' => TimetableBlockKind::Lesson,
            'start_time' => '08:00',
            'stop_time' => '08:45',
            'position' => 0,
        ];
    }

    /**
     * A break, such as recess, where no lesson goes.
     */
    public function recess(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Recess',
            'kind' => TimetableBlockKind::Recess,
        ]);
    }

    /**
     * Place the block between two clock times.
     */
    public function between(string $start, string $stop): static
    {
        return $this->state(fn (): array => ['start_time' => $start, 'stop_time' => $stop]);
    }
}
