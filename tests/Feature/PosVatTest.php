<?php

use App\Enums\SalePaymentType;
use App\Models\JournalLine;
use App\Models\Team;
use App\Models\User;
use App\Services\PosSaleService;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores and posts VAT when the merchant is tax registered', function () {
    $user = User::factory()->merchant()->create(['tax_number' => '123456789']);
    $team = Team::create(['name' => 'VAT team', 'slug' => 'vat-team']);
    $team->members()->attach($user, ['role' => 'owner']);
    (new ChartOfAccountsSeeder)->run($team);
    $this->actingAs($user);

    $product = \App\Models\MerchantProduct::create([
        'team_id' => $team->id,
        'name' => 'VAT product',
        'price' => 115.00,
        'cost' => 70.00,
        'stock_quantity' => 5,
        'is_active' => true,
    ]);

    $sale = app(PosSaleService::class)->createSale(
        $team,
        [[
            'merchant_product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 1.0,
            'unit_price' => 115.00,
        ]],
        SalePaymentType::CASH,
        115.00,
        null,
        'cash'
    );

    expect((float) $sale->vat_amount)->toBe(15.00)
        ->and((float) $sale->taxable_amount)->toBe(100.00);

    $vatLine = JournalLine::whereHas(
        'journalEntry',
        fn ($q) => $q->where('reference_type', \App\Models\PosSale::class)->where('reference_id', $sale->id),
    )->whereHas('account', fn ($q) => $q->where('code', '8002'))->first();

    expect($vatLine)->not->toBeNull()
        ->and((float) $vatLine->credit_amount)->toBe(15.00);
});

it('does not apply VAT for a merchant without a tax number', function () {
    $user = User::factory()->merchant()->create(['tax_number' => null]);
    $team = Team::create(['name' => 'No VAT team', 'slug' => 'no-vat-team']);
    $team->members()->attach($user, ['role' => 'owner']);
    (new ChartOfAccountsSeeder)->run($team);
    $this->actingAs($user);

    $sale = app(PosSaleService::class)->createSale(
        $team,
        [[
            'merchant_product_id' => null,
            'product_name' => 'Service',
            'quantity' => 1.0,
            'unit_price' => 100.00,
        ]],
        SalePaymentType::CASH,
        100.00,
        null,
        'cash'
    );

    expect((float) $sale->vat_amount)->toBe(0.00)
        ->and((float) $sale->taxable_amount)->toBe(100.00);
});
