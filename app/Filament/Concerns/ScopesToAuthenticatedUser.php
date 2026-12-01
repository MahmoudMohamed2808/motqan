<?php

namespace App\Filament\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Portal resources must never expose another customer's rows just because
 * both customers happen to share the same Filament tenant (a merchant
 * branch). Tenant scoping alone is not enough here.
 *
 * System admins keep the unscoped query.
 */
trait ScopesToAuthenticatedUser
{
    /** For models that carry user_id directly. */
    protected static function scopeToAuthenticatedUser(Builder $query): Builder
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->isAdmin()) {
            return $query;
        }

        return $query->where('user_id', $user->getKey());
    }

    /** For models owned through a user_merchant record. */
    protected static function scopeToAuthenticatedUserViaMerchant(Builder $query): Builder
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->isAdmin()) {
            return $query;
        }

        return $query->whereHas(
            'userMerchant',
            fn (Builder $q) => $q->where('user_id', $user->getKey()),
        );
    }
}
