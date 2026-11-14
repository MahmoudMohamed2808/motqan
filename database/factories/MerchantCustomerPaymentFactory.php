<?php

namespace Database\Factories;

use App\Models\MerchantCustomer;
use App\Models\MerchantCustomerPayment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantCustomerPayment>
 */
class MerchantCustomerPaymentFactory extends Factory
{
    protected $model = MerchantCustomerPayment::class;

    public function definition(): array
    {
        $amount = fake()->randomFloat(2, 50, 10000);

        return [
            'team_id' => Team::factory(),
            'merchant_customer_id' => MerchantCustomer::factory(),
            'payment_method' => fake()->randomElement(['cash', 'cash', 'bank_transfer', 'card']),
            'amount' => $amount,
            'applied_to_balance' => $amount,
            'surplus_to_credit' => 0,
            'received_by' => User::factory(),
        ];
    }

    public function prepaid(): static
    {
        return $this->state(fn (array $attributes) => [
            'applied_to_balance' => 0,
            'surplus_to_credit' => $attributes['amount'],
        ]);
    }
}
