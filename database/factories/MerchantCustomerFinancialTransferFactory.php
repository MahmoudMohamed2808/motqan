<?php

namespace Database\Factories;

use App\Enums\CustomerFinancialTransferPurpose;
use App\Enums\CustomerFinancialTransferStatus;
use App\Models\MerchantCustomer;
use App\Models\MerchantCustomerFinancialTransfer;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantCustomerFinancialTransfer>
 */
class MerchantCustomerFinancialTransferFactory extends Factory
{
    protected $model = MerchantCustomerFinancialTransfer::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'merchant_customer_id' => MerchantCustomer::factory(),
            'submitted_by' => User::factory(),
            'payment_method' => fake()->randomElement(['cash', 'bank_transfer', 'card']),
            'purpose' => fake()->randomElement(CustomerFinancialTransferPurpose::cases()),
            'amount' => fake()->randomFloat(2, 100, 8000),
            'status' => CustomerFinancialTransferStatus::PENDING,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CustomerFinancialTransferStatus::APPROVED,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CustomerFinancialTransferStatus::REJECTED,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'rejection_reason' => 'الإيصال غير واضح – برجاء إعادة الإرسال بصورة أوضح',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => ['status' => CustomerFinancialTransferStatus::CANCELLED]);
    }
}
