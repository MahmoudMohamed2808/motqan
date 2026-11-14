<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\UserMerchant;
use App\Models\UserMerchantWallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantWallet>
 */
class UserMerchantWalletFactory extends Factory
{
    protected $model = UserMerchantWallet::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_merchant_id' => UserMerchant::factory(),
            'account_name' => fake()->name(),
            'bank_account_number' => fake()->numerify('################'),
            'bank_name' => fake()->randomElement(['البنك الأهلي المصري', 'بنك مصر', 'بنك القاهرة', 'البنك التجاري الدولي', 'بنك الإسكندرية']),
            'is_active' => fake()->boolean(95),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
