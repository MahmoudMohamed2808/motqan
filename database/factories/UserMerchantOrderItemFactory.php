<?php

namespace Database\Factories;

use App\Enums\ProductUnit;
use App\Models\Team;
use App\Models\UserMerchantOrder;
use App\Models\UserMerchantOrderItem;
use App\Models\UserMerchantProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantOrderItem>
 */
class UserMerchantOrderItemFactory extends Factory
{
    protected $model = UserMerchantOrderItem::class;

    public function definition(): array
    {
        $qty = fake()->randomFloat(2, 1, 6);
        $price = fake()->randomFloat(2, 20, 3000);

        return [
            'team_id' => Team::factory(),
            'user_merchant_order_id' => UserMerchantOrder::factory(),
            'user_merchant_product_id' => UserMerchantProduct::factory(),
            'unit' => fake()->randomElement(ProductUnit::cases()),
            'quantity' => $qty,
            'price' => $price,
            'total_price' => round($qty * $price, 2),
        ];
    }
}
