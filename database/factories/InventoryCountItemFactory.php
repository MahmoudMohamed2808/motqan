<?php

namespace Database\Factories;

use App\Models\InventoryCount;
use App\Models\InventoryCountItem;
use App\Models\MerchantProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InventoryCountItem>
 */
class InventoryCountItemFactory extends Factory
{
    protected $model = InventoryCountItem::class;

    public function definition(): array
    {
        $book = fake()->randomFloat(2, 0, 300);
        $counted = max(0, round($book * fake()->randomFloat(2, 0.95, 1.05), 2));
        $cost = fake()->randomFloat(2, 5, 200);

        return [
            'inventory_count_id' => InventoryCount::factory(),
            'merchant_product_id' => MerchantProduct::factory(),
            'product_name' => 'صنف جرد – '.fake()->words(2, true),
            'book_quantity' => $book,
            'counted_quantity' => $counted,
            'variance_quantity' => round($counted - $book, 2),
            'unit_cost' => $cost,
            'book_value' => round($book * $cost, 2),
            'counted_value' => round($counted * $cost, 2),
            'variance_value' => round(($counted - $book) * $cost, 2),
        ];
    }

    public function uncounted(): static
    {
        return $this->state(fn (array $attributes) => [
            'counted_quantity' => null,
            'variance_quantity' => 0,
            'counted_value' => 0,
            'variance_value' => round(0 - $attributes['book_quantity'] * $attributes['unit_cost'], 2),
        ]);
    }
}
