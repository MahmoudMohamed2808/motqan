<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\User;
use App\Models\UserMerchant;
use App\Models\UserMerchantOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantOrder>
 */
class UserMerchantOrderFactory extends Factory
{
    protected $model = UserMerchantOrder::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_merchant_id' => UserMerchant::factory(),
            'user_id' => User::factory(),
            'order_number' => 'ORD-'.fake()->unique()->numberBetween(1, 999999),
            'total_price' => fake()->randomFloat(2, 100, 20000),
        ];
    }
}
