<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Announcement;
use App\Models\Berita;
use App\Models\Desa;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ($user->isSuperAdmin() || $user->isOperatorKecamatan()));
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Total Pengguna', User::count())
                ->description('Pengguna terdaftar')
                ->descriptionIcon('heroicon-m-users')
                ->color('success'),
            Stat::make('Total Desa', Desa::count())
                ->description('Desa di Kecamatan')
                ->descriptionIcon('heroicon-m-home-modern')
                ->color('info'),
            Stat::make('Berita Published', Berita::where('status', 'published')->count())
                ->description('Berita aktif')
                ->descriptionIcon('heroicon-m-newspaper')
                ->color('warning'),
            Stat::make('Pengumuman Aktif', Announcement::where('is_active', true)->count())
                ->description('Pengumuman saat ini')
                ->descriptionIcon('heroicon-m-megaphone')
                ->color('danger'),
        ];
    }
}
