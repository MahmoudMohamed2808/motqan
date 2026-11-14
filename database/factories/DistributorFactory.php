<?php

namespace Database\Factories;

use App\Models\Distributor;
use App\Models\Supplier;
use App\Models\Team;
use Database\Seeders\Data\EgyptianCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Distributor>
 */
class DistributorFactory extends Factory
{
    protected $model = Distributor::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'supplier_id' => Supplier::factory(),
            'name' => 'مندوب '.fake()->city(),
            'phone' => fake()->regexify('01[0125][0-9]{8}'),
            'contact_info' => fake()->randomElement(EgyptianCatalog::DISTRIBUTOR_NOTES),
            'is_active' => fake()->boolean(94),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
