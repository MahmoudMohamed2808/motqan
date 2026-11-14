<?php

namespace Database\Factories;

use App\Models\FiscalYearClosing;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\FiscalYearClosing>
 */
class FiscalYearClosingFactory extends Factory
{
    protected $model = FiscalYearClosing::class;

    public function definition(): array
    {
        $revenue = fake()->randomFloat(2, 500000, 5000000);
        $expense = round($revenue * fake()->randomFloat(2, 0.55, 0.85), 2);

        return [
            'team_id' => Team::factory(),
            'fiscal_year' => (int) date('Y') - 1,
            'closing_date' => (date('Y') - 1).'-12-31',
            'status' => 'draft',
            'total_revenue' => $revenue,
            'total_expense' => $expense,
            'net_income' => round($revenue - $expense, 2),
            'notes' => 'مسودة إقفال السنة المالية – بانتظار مراجعة المحاسب',
            'closed_by' => User::factory(),
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'posted', 'posted_at' => now()]);
    }

    public function locked(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'locked', 'posted_at' => now()]);
    }
}
