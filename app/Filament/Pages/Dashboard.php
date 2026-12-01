<?php

namespace App\Filament\Pages;

use App\Models\Team;
use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function mount(): void
    {
        $user = auth()->user();

        // Shop statistics require an active tenant. A merchant without a
        // branch must stay on the dashboard to register one first.
        if ($user instanceof User
            && $user->isMerchant()
            && ! $user->isAdmin()
            && filament()->getTenant() instanceof Team) {
            $this->redirect(MerchantStatisticsDashboard::getUrl(), navigate: true);
        }
    }

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->isUser() || $user->isAdmin();
    }

    /**
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        $user = auth()->user();

        if ($user instanceof User && $user->isMerchant() && ! $user->isAdmin()) {
            return [];
        }

        $widgets = parent::getWidgets();

        if ($user instanceof User && ($user->isUser() || $user->isAdmin())) {
            $widgets[] = \App\Filament\Widgets\SharedStatementsAlertWidget::class;
        }

        return $widgets;
    }
}
