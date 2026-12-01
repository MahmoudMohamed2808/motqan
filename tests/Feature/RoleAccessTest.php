<?php

use App\Enums\UserType;
use App\Filament\Pages\FiscalYearClosingPage;
use App\Filament\Pages\PosTerminal;
use App\Filament\Resources\Accounts\Pages\ManageAccountsTree;
use App\Filament\Resources\Budgets\BudgetResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\PosSales\PosSaleResource;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makeTeamWithMember(string $userRole, string $pivotRole, bool $isStaff = false): array
{
    $user = User::factory()->create(['role' => $userRole, 'is_staff' => $isStaff]);
    $team = Team::create(['name' => 'Test Team', 'slug' => 'test-team-'.Str::random(6)]);

    if ($pivotRole !== '') {
        $team->members()->attach($user, ['role' => $pivotRole]);
    }

    return [$user, $team];
}

it('lets cashier staff (USER + member pivot + staff flag) open POS but not journals', function () {
    [$user, $team] = makeTeamWithMember(UserType::USER->value, 'member', true);

    $this->actingAs($user);
    Filament::setTenant($team);

    expect(PosTerminal::canAccess())->toBeTrue()
        ->and(PosSaleResource::canAccess())->toBeTrue()
        ->and(JournalEntryResource::canAccess())->toBeFalse()
        ->and(FiscalYearClosingPage::canAccess())->toBeFalse();
});

it('lets accountant staff (USER + admin pivot) open journals and year closing', function () {
    [$user, $team] = makeTeamWithMember(UserType::USER->value, 'admin', true);

    $this->actingAs($user);
    Filament::setTenant($team);

    expect(PosTerminal::canAccess())->toBeTrue()
        ->and(JournalEntryResource::canAccess())->toBeTrue()
        ->and(FiscalYearClosingPage::canAccess())->toBeTrue();
});

it('lets the shop owner (MERCHANT + owner pivot) open everything in the shop', function () {
    [$user, $team] = makeTeamWithMember(UserType::MERCHANT->value, 'owner');

    $this->actingAs($user);
    Filament::setTenant($team);

    expect(PosTerminal::canAccess())->toBeTrue()
        ->and(JournalEntryResource::canAccess())->toBeTrue()
        ->and(FiscalYearClosingPage::canAccess())->toBeTrue();
});

it('gives the system admin access without any team', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);
    Filament::setTenant(null);

    expect($admin->isAdmin())->toBeTrue()
        ->and(PosTerminal::canAccess())->toBeTrue()
        ->and(JournalEntryResource::canAccess())->toBeTrue();
});

it('denies shop pages to a user with no team membership', function () {
    [$user, $team] = makeTeamWithMember(UserType::USER->value, '');

    $this->actingAs($user);
    Filament::setTenant($team);

    expect(PosTerminal::canAccess())->toBeFalse()
        ->and(JournalEntryResource::canAccess())->toBeFalse();
});

it('denies shop pages to portal customers (USER + member pivot, no staff flag)', function () {
    // Same role + pivot as the cashier, but not staff: the customer portal.
    [$user, $team] = makeTeamWithMember(UserType::USER->value, 'member', false);

    $this->actingAs($user);
    Filament::setTenant($team);

    expect($user->isShopStaff($team))->toBeFalse()
        ->and(PosTerminal::canAccess())->toBeFalse()
        ->and(PosSaleResource::canAccess())->toBeFalse()
        ->and(JournalEntryResource::canAccess())->toBeFalse()
        ->and(BudgetResource::canAccess())->toBeTrue();
});

it('denies portal customers access to shop pages when no tenant is selected', function () {
    [$user] = makeTeamWithMember(UserType::USER->value, 'member', false);

    $this->actingAs($user);
    Filament::setTenant(null);

    expect(PosTerminal::canAccess())->toBeFalse()
        ->and(JournalEntryResource::canAccess())->toBeFalse()
        ->and(ManageAccountsTree::canAccess())->toBeFalse();
});

it('denies shop staff access to shop pages when no tenant is selected', function () {
    [$user] = makeTeamWithMember(UserType::USER->value, 'member', true);

    $this->actingAs($user);
    Filament::setTenant(null);

    expect(PosTerminal::canAccess())->toBeFalse()
        ->and(JournalEntryResource::canAccess())->toBeFalse();
});

it('does not turn a registered customer into shop staff through the personal team', function () {
    $user = User::factory()->create(['role' => UserType::USER->value, 'is_staff' => false]);
    $personalTeam = $user->createPersonalTeam();

    $this->actingAs($user);
    Filament::setTenant($personalTeam);

    expect($user->fresh()->teams()->first()->pivot->role)->toBe('member')
        ->and($user->isShopStaff($personalTeam))->toBeFalse()
        ->and(PosTerminal::canAccess())->toBeFalse()
        ->and(JournalEntryResource::canAccess())->toBeFalse()
        ->and(FiscalYearClosingPage::canAccess())->toBeFalse()
        ->and(BudgetResource::canAccess())->toBeTrue();
});

it('lets system admin open the accounts tree without a tenant', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);
    Filament::setTenant(null);

    expect(ManageAccountsTree::canAccess())->toBeTrue();
});

it('denies printing barcodes of a tenant the user does not belong to', function () {
    [$user] = makeTeamWithMember(UserType::USER->value, 'member', true);
    $otherTeam = Team::create(['name' => 'Other', 'slug' => 'other-'.Str::random(6)]);
    $productId = DB::table('merchant_products')->insertGetId([
        'team_id' => $otherTeam->id,
        'name' => 'Other product',
        'price' => 10,
        'cost' => 5,
        'stock_quantity' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('merchant.products.print-barcodes', ['tenant' => $otherTeam->slug, 'ids' => [$productId]]))
        ->assertForbidden();
});

it('lets shop staff print barcodes for their own tenant', function () {
    [$user, $team] = makeTeamWithMember(UserType::USER->value, 'member', true);
    $productId = DB::table('merchant_products')->insertGetId([
        'team_id' => $team->id,
        'name' => 'Own product',
        'price' => 10,
        'cost' => 5,
        'stock_quantity' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('merchant.products.print-barcodes', ['tenant' => $team->slug, 'ids' => [$productId]]))
        ->assertOk();
});
