<?php

namespace Database\Factories;

use App\Enums\UserType;
use Database\Seeders\Data\EgyptianNames;
use Database\Seeders\Data\EgyptianPlaces;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    protected static int $seq = 0;

    public function definition(): array
    {
        $female = fake()->boolean(40);
        $first = $female
            ? fake()->randomElement(EgyptianNames::FEMALE_FIRST)
            : fake()->randomElement(EgyptianNames::MALE_FIRST);
        $name = $first.' '.fake()->randomElement(EgyptianNames::FATHERS).' '.fake()->randomElement(EgyptianNames::FAMILIES);
        static::$seq++;
        $handle = EgyptianNames::transliterate($first).'.'.static::$seq.round(mt_rand(10, 99));

        return [
            'name' => $name,
            'email' => $handle.'@'.fake()->randomElement(EgyptianNames::EMAIL_DOMAINS),
            'email_verified_at' => fake()->boolean(92) ? now()->subDays(rand(0, 700)) : null,
            'password' => static::$password ??= \Illuminate\Support\Facades\Hash::make('password'),
            'role' => UserType::USER->value,
            'is_staff' => false,
            'currency' => 'EGP',
            'address' => EgyptianPlaces::randomAddress(),
            'phone' => fake()->regexify('01[0125][0-9]{8}'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['email_verified_at' => null]);
    }

    public function user(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserType::USER->value]);
    }

    public function merchant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserType::MERCHANT->value,
            'business_name' => 'محلات '.fake()->randomElement(EgyptianNames::FAMILIES).' للتجارة',
            'business_activity' => fake()->randomElement(\Database\Seeders\Data\ArabicTexts::BUSINESS_ACTIVITIES),
            'business_location' => EgyptianPlaces::randomShortAddress(),
            'tax_number' => (string) fake()->numberBetween(100000000, 999999999),
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserType::ADMIN->value]);
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes) => ['is_staff' => true]);
    }

    public function salaried(): static
    {
        return $this->state(fn (array $attributes) => [
            'salary' => fake()->randomFloat(2, 6000, 60000),
            'min_spending_limit' => fake()->randomFloat(2, 500, 3000),
            'max_spending_limit' => fake()->randomFloat(2, 5000, 40000),
            'max_debt_limit' => fake()->randomFloat(2, 2000, 20000),
        ]);
    }
}
