<?php

namespace Database\Factories;

use App\Models\MerchantProduct;
use App\Models\PosExchangeItem;
use App\Models\PosSaleReturn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PosExchangeItem>
 */
class PosExchangeItemFactory extends Factory
{
    protected $model = PosExchangeItem::class;

    public function definition(): array
    {
        $qty = fake()->randomFloat(2, 1, 3);
        $price = fake()->randomFloat(2, 10, 300);

        return [
            'pos_sale_return_id' => PosSaleReturn::factory(),
            'merchant_product_id' => MerchantProduct::factory(),
            'product_name' => 'صنف بديل – '.fake()->words(2, true),
            'quantity' => $qty,
            'unit_price' => $price,
            'total_price' => round($qty * $price, 2),
            'unit_cost' => round($price * 0.8, 2),
        ];
    }
}
