<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\MerchantProduct;
use App\Models\StockMovement;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StockMovement>
 */
class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    public function definition(): array
    {
        $type = fake()->randomElement([StockMovementType::PURCHASE, StockMovementType::SALE]);
        $qty = fake()->randomFloat(2, 1, 50);
        $cost = fake()->randomFloat(2, 5, 200);

        return [
            'team_id' => Team::factory(),
            'merchant_product_id' => MerchantProduct::factory(),
            'movement_type' => $type,
            'direction' => $type->direction(),
            'quantity' => $qty,
            'unit_cost' => $cost,
            'total_cost' => round($qty * $cost, 2),
            'quantity_before' => 100,
            'quantity_after' => $type->direction() === 'in' ? 100 + $qty : max(0, 100 - $qty),
        ];
    }

    public function ofType(StockMovementType $type): static
    {
        return $this->state(fn (array $attributes) => [
            'movement_type' => $type,
            'direction' => $type->direction(),
        ]);
    }
}
