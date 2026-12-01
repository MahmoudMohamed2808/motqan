<?php

namespace App\Models\Concerns;

use App\Enums\TeamRole;
use App\Enums\UserType;
use App\Models\Team;
use Filament\Facades\Filament;

trait HasUserRole
{
    public function getUserType(): UserType
    {
        $role = $this->role;

        if ($role instanceof UserType) {
            return $role;
        }

        return UserType::from($role);
    }

    public function isAdmin(): bool
    {
        return $this->getUserType() === UserType::ADMIN;
    }

    public function isUser(): bool
    {
        return $this->getUserType() === UserType::USER;
    }

    public function isMerchant(): bool
    {
        return $this->getUserType() === UserType::MERCHANT;
    }

    public function hasAnyRole(array $roles): bool
    {
        $values = array_map(
            fn ($role) => $role instanceof UserType ? $role->value : $role,
            $roles,
        );

        return in_array($this->getUserType()->value, $values, true);
    }

    /**
     * Pivot role of this user inside a team (owner/admin/member).
     * Pass null to resolve the current Filament tenant.
     */
    public function teamRoleFor(?Team $team = null): ?TeamRole
    {
        $team ??= Filament::getTenant();

        if (! $team instanceof Team) {
            return null;
        }

        // teams() relation carries the pivot; query it directly so this
        // works even when the relation is not already loaded.
        $pivotRole = $this->teams()
            ->whereKey($team->getKey())
            ->first()
            ?->pivot
            ?->role;

        return TeamRole::tryFromPivot(is_string($pivotRole) ? $pivotRole : null);
    }

    public function hasAnyTeamRole(array $roles, ?Team $team = null): bool
    {
        $role = $this->teamRoleFor($team);

        if (! $role instanceof TeamRole) {
            return false;
        }

        $values = array_map(
            fn ($r) => $r instanceof TeamRole ? $r->value : $r,
            $roles,
        );

        return in_array($role->value, $values, true);
    }

    public function isTeamOwner(?Team $team = null): bool
    {
        return $this->teamRoleFor($team) === TeamRole::OWNER;
    }

    public function isTeamAdmin(?Team $team = null): bool
    {
        $role = $this->teamRoleFor($team);

        return $role === TeamRole::OWNER || $role === TeamRole::ADMIN;
    }

    /**
     * Shop employee check: separates staff (cashier/accountant/owner) from
     * portal customers. Both groups can be users.role=USER + team member,
     * so the explicit is_staff flag is the tiebreaker.
     *
     * A team pivot is NOT enough here: registered customers own a personal
     * team, so treating every owner/admin pivot as staff would silently give
     * every customer access to the merchant accounting screens. The pivot is
     * checked separately by HasRoleAccess::allowedTeamRoles().
     */
    public function isShopStaff(?Team $team = null): bool
    {
        if ($this->isAdmin() || $this->isMerchant()) {
            return true;
        }

        return (bool) ($this->is_staff ?? false);
    }
}
