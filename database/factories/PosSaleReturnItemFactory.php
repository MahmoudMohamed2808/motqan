<?php

namespace Database\Factories;

use App\Models\PosSaleItem;
use App\Models\PosSaleReturn;
use App\Models\PosSaleReturnItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PosSaleReturnItem>
 */
class PosSaleReturnItemFactory extends Factory
{
    protected $model = PosSaleReturnItem::class;

    public function definition(): array
    {
        $qty = fake()->randomFloat(2, 1, 3);
        $price = fake()->randomFloat(2, 10, 300);

        return [
            'pos_sale_return_id' => PosSaleReturn::factory(),
            'pos_sale_item_id' => PosSaleItem::factory(),
            'product_name' => 'صنف مرتجع – '.fake()->words(2, true),
            'quantity_returned' => $qty,
            'unit_price' => $price,
            'total_price' => round($qty * $price, 2),
            'unit_cost' => round($price * 0.8, 2),
            'return_reason' => fake()->randomElement(['defective', 'changed_mind', 'wrong_item', 'other']),
            'item_condition' => fake()->randomElement(['resellable', 'resellable', 'resellable', 'damaged', 'disposed']),
        ];
    }

    public function damaged(): static
    {
        return $this->state(fn (array $attributes) => ['item_condition' => 'damaged']);
    }
}
