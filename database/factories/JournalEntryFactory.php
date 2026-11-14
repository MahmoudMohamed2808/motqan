<?php

namespace Database\Factories;

use App\Enums\JournalEntryStatus;
use App\Models\JournalEntry;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    protected $model = JournalEntry::class;

    public function definition(): array
    {
        $date = fake()->dateTimeBetween('-2 years', 'now');

        return [
            'team_id' => Team::factory(),
            'entry_number' => str_pad((string) fake()->unique()->numberBetween(1, 9999999), 7, '0', STR_PAD_LEFT),
            'entry_date' => $date->format('Y-m-d'),
            'description' => 'قيد يومية – '.fake()->words(3, true),
            'status' => JournalEntryStatus::POSTED,
            'created_by' => User::factory(),
            'posted_at' => $date,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => ['status' => JournalEntryStatus::DRAFT, 'posted_at' => null]);
    }

    public function void(): static
    {
        return $this->state(fn (array $attributes) => ['status' => JournalEntryStatus::VOID]);
    }
}
