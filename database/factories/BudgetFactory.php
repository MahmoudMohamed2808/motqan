<?php

namespace Database\Factories;

use App\Enums\BudgetPeriod;
use App\Models\Budget;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Budget>
 */
class BudgetFactory extends Factory
{
    protected $model = Budget::class;

    public function definition(): array
    {
        $limit = fake()->randomFloat(2, 10000, 150000);
        $spent = round($limit * fake()->randomFloat(2, 0.2, 1.1), 2);

        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'name' => fake()->randomElement(['ميزانية المحل الشهرية', 'ميزانية البيت', 'ميزانية المصروفات', 'ميزانية التشغيل']),
            'period' => fake()->randomElement(BudgetPeriod::cases()),
            'total_limit' => $limit,
            'spent_amount' => $spent,
            'remaining_amount' => round($limit - $spent, 2),
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'alert_percentage' => 80,
            'is_active' => true,
            'auto_renew' => fake()->boolean(30),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
