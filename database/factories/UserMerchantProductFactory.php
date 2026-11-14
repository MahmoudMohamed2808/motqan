<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\UserMerchant;
use App\Models\UserMerchantProduct;
use Database\Seeders\Data\ArabicTexts;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantProduct>
 */
class UserMerchantProductFactory extends Factory
{
    protected $model = UserMerchantProduct::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_merchant_id' => UserMerchant::factory(),
            'name' => fake()->randomElement(ArabicTexts::UM_PRODUCT_NAMES),
            'price' => fake()->randomFloat(2, 50, 5000),
            'barcode' => fake()->boolean(80) ? fake()->unique()->numerify('#############') : null,
            'brand' => fake()->randomElement(ArabicTexts::UM_BRANDS),
            'is_active' => fake()->boolean(93),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
