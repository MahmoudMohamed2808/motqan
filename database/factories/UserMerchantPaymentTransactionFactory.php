<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentTransactionStatus;
use App\Models\Team;
use App\Models\User;
use App\Models\UserMerchant;
use App\Models\UserMerchantPaymentTransaction;
use App\Models\UserMerchantWallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserMerchantPaymentTransaction>
 */
class UserMerchantPaymentTransactionFactory extends Factory
{
    protected $model = UserMerchantPaymentTransaction::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'user_merchant_id' => UserMerchant::factory(),
            'user_merchant_wallet_id' => UserMerchantWallet::factory(),
            'transaction_number' => 'TXN-'.str_pad((string) fake()->unique()->numberBetween(1, 99999999), 8, '0', STR_PAD_LEFT),
            'amount' => fake()->randomFloat(2, 100, 15000),
            'payment_method' => fake()->randomElement(PaymentMethod::cases()),
            'status' => fake()->randomElement([
                PaymentTransactionStatus::COMPLETED, PaymentTransactionStatus::COMPLETED,
                PaymentTransactionStatus::COMPLETED, PaymentTransactionStatus::PENDING,
                PaymentTransactionStatus::FAILED, PaymentTransactionStatus::CANCELLED,
            ]),
            'payment_date' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PaymentTransactionStatus::COMPLETED]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PaymentTransactionStatus::PENDING]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PaymentTransactionStatus::FAILED]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PaymentTransactionStatus::CANCELLED]);
    }
}
