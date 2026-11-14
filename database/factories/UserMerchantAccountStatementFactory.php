<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\User;
use App\Models\UserMerchant;
use App\Models\UserMerchantAccountStatement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantAccountStatement>
 */
class UserMerchantAccountStatementFactory extends Factory
{
    protected $model = UserMerchantAccountStatement::class;

    public function definition(): array
    {
        $credit = fake()->randomFloat(2, 500, 30000);
        $debit = round($credit * fake()->randomFloat(2, 0.2, 0.9), 2);

        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'user_merchant_id' => UserMerchant::factory(),
            'debit_amount' => $debit,
            'credit_amount' => $credit,
            'balance' => round($credit - $debit, 2),
            'transaction_type' => fake()->randomElement(['order', 'payment', 'refund']),
            'transaction_date' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
        ];
    }
}
