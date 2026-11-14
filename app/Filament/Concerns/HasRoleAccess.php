<?php

namespace App\Filament\Concerns;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;

trait HasRoleAccess
{
    abstract protected static function allowedRoles(): array;

    /**
     * Extra gate on the team_user pivot (owner/admin/member).
     * Empty = no team restriction (legacy behaviour).
     * Override per page/resource to scope USER staff inside a team.
     *
     * @return array<TeamRole|string>
     */
    protected static function allowedTeamRoles(): array
    {
        return [];
    }

    /**
     * Staff-only gate: when true, portal customers (USER + member pivot
     * without the is_staff flag) are denied even if the role/team gates
     * above pass. Merchants and team owner/admin pivots count as staff.
     */
    protected static function requiresShopStaff(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->hasAnyRole(static::allowedRoles())) {
            return false;
        }

        $allowedTeamRoles = static::allowedTeamRoles();
        $tenant = Filament::getTenant();

        if ($allowedTeamRoles !== [] && $tenant instanceof Team) {
            if (! $user->hasAnyTeamRole($allowedTeamRoles, $tenant)) {
                return false;
            }
        }

        // No tenant selected yet (tenant picker, system pages) → fall back
        // to the users.role check so navigation does not vanish. Data is
        // still scoped by ApplyTenantScopes once a tenant is active.
        if (static::requiresShopStaff() && $tenant instanceof Team) {
            return $user->isShopStaff($tenant);
        }

        return true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }
}
