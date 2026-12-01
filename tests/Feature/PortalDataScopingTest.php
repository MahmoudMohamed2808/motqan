<?php

use App\Enums\UserType;
use App\Filament\Resources\UserMerchantWallets\UserMerchantWalletResource;
use App\Filament\Resources\UserMerchants\UserMerchantResource;
use App\Models\Team;
use App\Models\User;
use App\Models\UserMerchant;
use App\Models\UserMerchantWallet;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function portalScopingFixture(): array
{
    $team = Team::create(['name' => 'Shared branch', 'slug' => 'shared-'.Str::random(6)]);

    $customers = collect([1, 2])->map(function (int $i) use ($team): User {
        $user = User::factory()->create([
            'role' => UserType::USER,
            'is_staff' => false,
        ]);
        $team->members()->attach($user, ['role' => 'member']);

        return $user;
    });

    foreach ($customers as $i => $customer) {
        $merchant = UserMerchant::create([
            'team_id' => $team->id,
            'user_id' => $customer->id,
            'name' => 'Merchant '.$i,
            'email' => 'merchant'.$i.'@example.test',
            'phone' => '0100000000'.$i,
        ]);

        UserMerchantWallet::create([
            'team_id' => $team->id,
            'user_merchant_id' => $merchant->id,
            'account_name' => 'Wallet '.$i,
            'bank_account_number' => '123456'.$i,
            'bank_name' => 'Test Bank',
        ]);
    }

    return [$team, $customers[0], $customers[1]];
}

it('shows a customer only their own merchants inside a shared branch', function () {
    [$team, $customer] = portalScopingFixture();

    $this->actingAs($customer);
    Filament::setTenant($team);

    $query = UserMerchantResource::getEloquentQuery();

    expect($query->count())->toBe(1)
        ->and((int) $query->first()->user_id)->toBe($customer->id);
});

it('shows a customer only wallets belonging to their own merchants', function () {
    [$team, $customer] = portalScopingFixture();

    $this->actingAs($customer);
    Filament::setTenant($team);

    expect(UserMerchantWalletResource::getEloquentQuery()->count())->toBe(1);
});

it('keeps the unscoped portal view for system admins', function () {
    [$team] = portalScopingFixture();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);
    Filament::setTenant($team);

    expect(UserMerchantResource::getEloquentQuery()->count())->toBe(2);
});
