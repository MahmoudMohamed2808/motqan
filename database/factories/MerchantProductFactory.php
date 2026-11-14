<?php

namespace Database\Factories;

use App\Models\MerchantProduct;
use App\Models\Team;
use Database\Seeders\Data\EgyptianCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantProduct>
 */
class MerchantProductFactory extends Factory
{
    protected $model = MerchantProduct::class;

    public function definition(): array
    {
        [$name, $sku, $price, $cost, $unit] = fake()->randomElement(EgyptianCatalog::PRODUCTS);
        $price = $price * fake()->randomFloat(2, 0.9, 1.15);

        return [
            'team_id' => Team::factory(),
            'name' => $name,
            'sku' => 'BRK-'.$sku.'-'.fake()->numberBetween(100, 999),
            'barcode' => '622'.fake()->unique()->numerify('##########'),
            'price' => round($price, 2),
            'cost' => round($price * 0.8, 2),
            'stock_quantity' => fake()->numberBetween(0, 500),
            'unit' => $unit,
            'is_active' => fake()->boolean(94),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => ['stock_quantity' => 0]);
    }
}
