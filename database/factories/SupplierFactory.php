<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\Team;
use Database\Seeders\Data\EgyptianNames;
use Database\Seeders\Data\EgyptianPlaces;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => 'شركة '.fake()->randomElement(EgyptianNames::FAMILIES).' '.fake()->randomElement(['للتجارة', 'للتوريدات', 'للأغذية', 'للجملة']),
            'phone' => '0'.fake()->randomElement([2, 3, 4, 5]).fake()->numerify('########'),
            'email' => fake()->unique()->companyEmail(),
            'tax_number' => (string) fake()->numberBetween(100000000, 999999999),
            'balance' => 0,
            'is_active' => fake()->boolean(94),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
