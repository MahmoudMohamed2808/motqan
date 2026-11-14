<?php

namespace Database\Factories;

use App\Models\MerchantProduct;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PosSaleItem>
 */
class PosSaleItemFactory extends Factory
{
    protected $model = PosSaleItem::class;

    public function definition(): array
    {
        $qty = fake()->randomFloat(2, 1, 5);
        $price = fake()->randomFloat(2, 10, 500);

        return [
            'pos_sale_id' => PosSale::factory(),
            'merchant_product_id' => MerchantProduct::factory(),
            'product_name' => 'صنف – '.fake()->words(2, true),
            'quantity' => $qty,
            'unit_price' => $price,
            'total' => round($qty * $price, 2),
        ];
    }
}
