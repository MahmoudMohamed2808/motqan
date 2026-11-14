<?php

namespace Database\Factories;

use App\Enums\SalePaymentType;
use App\Models\MerchantCustomer;
use App\Models\PosSale;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PosSale>
 */
class PosSaleFactory extends Factory
{
    protected $model = PosSale::class;

    public function definition(): array
    {
        $total = fake()->randomFloat(2, 30, 8000);

        return [
            'team_id' => Team::factory(),
            'sale_number' => str_pad((string) fake()->unique()->numberBetween(1, 9999999), 7, '0', STR_PAD_LEFT),
            'total_amount' => $total,
            'paid_amount' => $total,
            'credit_amount' => 0,
            'customer_credit_applied' => 0,
            'payment_type' => SalePaymentType::CASH,
            'payment_method' => 'cash',
            'status' => 'completed',
            'sold_by' => User::factory(),
        ];
    }

    public function credit(): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_type' => SalePaymentType::CREDIT,
            'merchant_customer_id' => MerchantCustomer::factory(),
            'paid_amount' => 0,
            'credit_amount' => $attributes['total_amount'],
            'payment_method' => null,
        ]);
    }

    public function partial(): static
    {
        return $this->state(function (array $attributes) {
            $paid = round($attributes['total_amount'] / 2, 2);

            return [
                'payment_type' => SalePaymentType::PARTIAL,
                'merchant_customer_id' => MerchantCustomer::factory(),
                'paid_amount' => $paid,
                'credit_amount' => round($attributes['total_amount'] - $paid, 2),
                'payment_method' => 'cash',
            ];
        });
    }
}
