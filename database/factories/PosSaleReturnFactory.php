<?php

namespace Database\Factories;

use App\Enums\RefundMethod;
use App\Enums\ReturnType;
use App\Models\PosSale;
use App\Models\PosSaleReturn;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PosSaleReturn>
 */
class PosSaleReturnFactory extends Factory
{
    protected $model = PosSaleReturn::class;

    public function definition(): array
    {
        $returned = fake()->randomFloat(2, 20, 2000);

        return [
            'team_id' => Team::factory(),
            'pos_sale_id' => PosSale::factory(),
            'return_number' => 'RTN-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'return_type' => ReturnType::RETURN,
            'refund_method' => RefundMethod::CASH,
            'returned_amount' => $returned,
            'refunded_to_customer' => $returned,
            'status' => 'completed',
        ];
    }

    public function exchange(): static
    {
        return $this->state(fn (array $attributes) => ['return_type' => ReturnType::EXCHANGE]);
    }

    public function creditNote(): static
    {
        return $this->state(fn (array $attributes) => [
            'refund_method' => RefundMethod::CREDIT_NOTE,
            'refunded_to_customer' => 0,
            'credit_note_amount' => $attributes['returned_amount'],
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'voided']);
    }
}
