<?php

use App\Enums\UserType;
use App\Filament\Pages\FiscalYearClosingPage;
use App\Filament\Pages\PosTerminal;
use App\Filament\Resources\Budgets\BudgetResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\PosSales\PosSaleResource;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
