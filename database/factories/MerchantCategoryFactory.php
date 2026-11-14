<?php

namespace Database\Factories;

use App\Models\MerchantCategory;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MerchantCategory>
 */
class MerchantCategoryFactory extends Factory
{
    protected $model = MerchantCategory::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => fake()->randomElement(['بقالة', 'ألبان وأجبان', 'منظفات', 'عطارة', 'مشروبات', 'مجمدات', 'عناية شخصية', 'حلويات']),
        ];
    }
}
