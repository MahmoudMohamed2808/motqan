<?php

namespace Database\Factories;

use App\Models\MerchantCustomer;
use App\Models\Team;
use Database\Seeders\Data\EgyptianNames;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantCustomer>
 */
class MerchantCustomerFactory extends Factory
{
    protected $model = MerchantCustomer::class;

    public function definition(): array
    {
        $female = fake()->boolean(35);
        $first = $female
            ? fake()->randomElement(EgyptianNames::FEMALE_FIRST)
            : fake()->randomElement(EgyptianNames::MALE_FIRST);

        return [
            'team_id' => Team::factory(),
            'name' => $first.' '.fake()->randomElement(EgyptianNames::FATHERS).' '.fake()->randomElement(EgyptianNames::FAMILIES),
            'phone' => fake()->regexify('01[0125][0-9]{8}'),
            'balance' => 0,
            'credit_balance' => 0,
            'is_active' => fake()->boolean(95),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function debtor(): static
    {
        return $this->state(fn (array $attributes) => ['balance' => fake()->randomFloat(2, 100, 15000)]);
    }
}
