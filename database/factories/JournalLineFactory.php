<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\JournalLine>
 */
class JournalLineFactory extends Factory
{
    protected $model = JournalLine::class;

    public function definition(): array
    {
        return [
            'journal_entry_id' => JournalEntry::factory(),
            'account_id' => Account::factory(),
            'debit_amount' => 0,
            'credit_amount' => fake()->randomFloat(2, 50, 20000),
            'description' => 'سطر قيد – '.fake()->words(2, true),
        ];
    }

    public function debit(float $amount = 1000): static
    {
        return $this->state(fn (array $attributes) => ['debit_amount' => $amount, 'credit_amount' => 0]);
    }

    public function credit(float $amount = 1000): static
    {
        return $this->state(fn (array $attributes) => ['debit_amount' => 0, 'credit_amount' => $amount]);
    }
}
