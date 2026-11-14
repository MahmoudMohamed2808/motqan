<?php

namespace Database\Factories;

use App\Models\MerchantCustomer;
use App\Models\MerchantCustomerStatementShare;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantCustomerStatementShare>
 */
class MerchantCustomerStatementShareFactory extends Factory
{
    protected $model = MerchantCustomerStatementShare::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'merchant_customer_id' => MerchantCustomer::factory(),
            'user_id' => User::factory(),
            'shared_by' => User::factory(),
            'is_active' => true,
            'shared_at' => fake()->dateTimeBetween('-6 months', 'now'),
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'closed_by' => User::factory(),
            'closed_at' => now(),
        ]);
    }
}
