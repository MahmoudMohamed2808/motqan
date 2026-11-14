<?php

namespace Database\Factories;

use App\Enums\MerchantPaymentAccountType;
use App\Models\MerchantPaymentAccount;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantPaymentAccount>
 */
class MerchantPaymentAccountFactory extends Factory
{
    protected $model = MerchantPaymentAccount::class;

    public function definition(): array
    {
        $type = fake()->randomElement(MerchantPaymentAccountType::cases());

        return [
            'team_id' => Team::factory(),
            'type' => $type,
            'name' => $type === MerchantPaymentAccountType::BANK
                ? fake()->randomElement(['البنك الأهلي المصري', 'بنك مصر', 'انستاباي المحل', 'فودافون كاش المحل', 'بنك القاهرة'])
                : fake()->randomElement(['ماكينة فيزا المحل', 'ماكينة ماستركارد', 'مدى']),
            'account_number' => strtoupper(fake()->bothify('??-############')),
            'is_active' => true,
            'is_default' => false,
        ];
    }

    public function bank(): static
    {
        return $this->state(fn (array $attributes) => ['type' => MerchantPaymentAccountType::BANK]);
    }

    public function card(): static
    {
        return $this->state(fn (array $attributes) => ['type' => MerchantPaymentAccountType::CARD]);
    }

    public function default(): static
    {
        return $this->state(fn (array $attributes) => ['is_default' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
