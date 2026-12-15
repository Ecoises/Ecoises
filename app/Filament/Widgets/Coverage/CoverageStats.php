<?php

namespace App\Filament\Widgets\Coverage;

use App\Filament\Pages\EcologyCoverage;
use App\Services\Biodiversity\RegionSpeciesService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class CoverageStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    // Solo se muestra en la página de cobertura, no en el escritorio.
    protected static bool $isDiscovered = false;

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $code = EcologyCoverage::selectedRegion($this->pageFilters);
        // Se recalcula como mucho cada 5 minutos: son varios conteos sobre miles de especies.
        $c = Cache::remember("coverage:{$code}", 300, fn () => app(RegionSpeciesService::class)->coverage($code));

        if ($c['total'] === 0) {
            return [
                Stat::make('Especies del departamento', 0)
                    ->description('Aún no se han importado. Ejecuta: php artisan regions:import '.$code)
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray'),
            ];
        }

        $pct = fn (int $value): string => round(100 * $value / max(1, $c['in_catalog'])).' %';
        $texts = $c['own_text'] + $c['group_text'];

        return [
            Stat::make('Especies registradas en GBIF', number_format($c['total']))
                ->description(number_format($c['in_catalog']).' ya en el catálogo')
                ->icon('heroicon-o-map')
                ->color('info'),
            Stat::make('Con foto', $pct($c['photo']))
                ->description(number_format($c['gallery']).' con galería completa')
                ->icon('heroicon-o-photo')
                ->color($c['photo'] / max(1, $c['in_catalog']) >= 0.8 ? 'success' : 'warning'),
            Stat::make('Con texto ecológico', $pct($texts))
                ->description(number_format($c['own_text']).' propios · '.number_format($c['group_text']).' de su género o familia')
                ->icon('heroicon-o-sparkles')
                ->color($texts / max(1, $c['in_catalog']) >= 0.8 ? 'success' : 'warning'),
            Stat::make('Revisados por un experto', $pct($c['reviewed']))
                ->description(number_format($c['interactions']).' con interacciones consultadas')
                ->icon('heroicon-o-check-badge')
                ->color('gray'),
        ];
    }
}
