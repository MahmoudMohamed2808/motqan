<?php

namespace Database\Factories;

use App\Enums\InventoryCountStatus;
use App\Models\InventoryCount;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InventoryCount>
 */
class InventoryCountFactory extends Factory
{
    protected $model = InventoryCount::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'count_number' => 'INV-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'count_date' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'fiscal_year' => (int) date('Y'),
            'status' => InventoryCountStatus::DRAFT,
            'notes' => 'جرد دوري على الأصناف',
            'created_by' => User::factory(),
        ];
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => ['status' => InventoryCountStatus::IN_PROGRESS]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => InventoryCountStatus::COMPLETED]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => InventoryCountStatus::APPROVED,
            'approved_by' => User::factory(),
            'approved_at' => now(),
        ]);
    }
}
