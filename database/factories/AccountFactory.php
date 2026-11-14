<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\NormalBalance;
use App\Models\Account;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Account>
 */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    public function definition(): array
    {
        $type = fake()->randomElement(AccountType::cases());

        return [
            'team_id' => Team::factory(),
            'code' => '9'.fake()->unique()->numberBetween(100000, 999999),
            'name' => 'حساب '.fake()->words(2, true),
            'type' => $type,
            'normal_balance' => $type === AccountType::ASSET || $type === AccountType::EXPENSE ? NormalBalance::DEBIT : NormalBalance::CREDIT,
            'is_system' => false,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function system(): static
    {
        return $this->state(fn (array $attributes) => ['is_system' => true]);
    }
}
