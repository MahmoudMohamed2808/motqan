<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\User;
use App\Models\UserMerchant;
use App\Models\UserMerchantAccountEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantAccountEntry>
 */
class UserMerchantAccountEntryFactory extends Factory
{
    protected $model = UserMerchantAccountEntry::class;

    public function definition(): array
    {
        $amount = fake()->randomFloat(2, 100, 20000);
        $isCredit = fake()->boolean();

        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'user_merchant_id' => UserMerchant::factory(),
            'entry_number' => 'UME-'.str_pad((string) fake()->unique()->numberBetween(1, 9999999), 7, '0', STR_PAD_LEFT),
            'entry_type' => $isCredit ? 'credit' : 'debit',
            'amount' => $amount,
            'debit_amount' => $isCredit ? 0 : $amount,
            'credit_amount' => $isCredit ? $amount : 0,
            'description' => 'قيد حساب تاجر – '.fake()->words(3, true),
            'balance_after' => fake()->randomFloat(2, 0, 30000),
            'entry_date' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
            'created_by' => User::factory(),
        ];
    }

    public function credit(): static
    {
        return $this->state(fn (array $attributes) => [
            'entry_type' => 'credit', 'debit_amount' => 0, 'credit_amount' => $attributes['amount'],
        ]);
    }

    public function debit(): static
    {
        return $this->state(fn (array $attributes) => [
            'entry_type' => 'debit', 'debit_amount' => $attributes['amount'], 'credit_amount' => 0,
        ]);
    }
}
