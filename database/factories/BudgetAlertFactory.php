<?php

namespace Database\Factories;

use App\Enums\BudgetAlertType;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BudgetAlert>
 */
class BudgetAlertFactory extends Factory
{
    protected $model = BudgetAlert::class;

    public function definition(): array
    {
        $type = fake()->randomElement(BudgetAlertType::cases());
        $read = fake()->boolean(35);

        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'budget_id' => Budget::factory(),
            'type' => $type,
            'title' => match ($type) {
                BudgetAlertType::EXCEEDED => '🚨 تجاوزت ميزانيتك!',
                BudgetAlertType::DANGER => 'خطر: بند قرب النفاد',
                BudgetAlertType::WARNING => 'تنبيه: تجاوزت نسبة التنبيه',
                default => 'معلومة عن الميزانية',
            },
            'message' => 'تنبيه تلقائي من نظام متابعة الميزانية – راجع تفاصيل الصرف.',
            'trigger_percentage' => fake()->randomFloat(2, 50, 120),
            'current_amount' => fake()->randomFloat(2, 500, 50000),
            'is_read' => $read,
            'read_at' => $read ? now()->subDays(rand(0, 20)) : null,
        ];
    }

    public function unread(): static
    {
        return $this->state(fn (array $attributes) => ['is_read' => false, 'read_at' => null]);
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes) => ['is_read' => true, 'read_at' => now()]);
    }
}
