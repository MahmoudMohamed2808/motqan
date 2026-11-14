<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\User;
use App\Models\UserMerchant;
use Database\Seeders\Data\ArabicTexts;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchant>
 */
class UserMerchantFactory extends Factory
{
    protected $model = UserMerchant::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'name' => 'متجر '.fake()->words(2, true),
            'email' => fake()->unique()->companyEmail(),
            'phone' => fake()->regexify('01[0125][0-9]{8}'),
            'information' => fake()->randomElement(ArabicTexts::UM_MERCHANT_INFOS),
            'is_active' => fake()->boolean(92),
            'balance' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
