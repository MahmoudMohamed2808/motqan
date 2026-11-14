<?php

namespace Database\Factories;

use App\Models\Team;
use Database\Seeders\Data\EgyptianNames;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Team>
 */
class TeamFactory extends Factory
{
    protected $model = Team::class;

    public function definition(): array
    {
        $name = 'محلات '.fake()->randomElement(EgyptianNames::FAMILIES).' – '.fake()->randomElement(['القاهرة', 'الجيزة', 'الإسكندرية', 'المنصورة', 'طنطا', 'أسيوط']);

        return [
            'name' => $name,
            'slug' => Str::slug($name.'-'.fake()->unique()->numberBetween(1, 99999), '-', 'ar'),
            'description' => 'فرع تجاري – بيع بالتجزئة والجملة',
            'currency' => 'EGP',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
