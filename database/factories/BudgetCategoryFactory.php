<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\Data\EgyptianCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BudgetCategory>
 */
class BudgetCategoryFactory extends Factory
{
    protected $model = BudgetCategory::class;

    public function definition(): array
    {
        [$name, $desc, $icon, $color] = fake()->randomElement(EgyptianCatalog::BUDGET_CATEGORIES);
        $limit = fake()->randomFloat(2, 2000, 80000);
        $spent = round($limit * fake()->randomFloat(2, 0.1, 1.05), 2);

        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'budget_id' => Budget::factory(),
            'name' => $name,
            'description' => $desc,
            'budget_limit' => $limit,
            'spent_amount' => $spent,
            'icon' => $icon,
            'color' => $color,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
