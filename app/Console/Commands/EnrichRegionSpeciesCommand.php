<?php

namespace App\Console\Commands;

use App\Jobs\EnrichSpeciesJob;
use App\Models\Taxa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

/**
 * Completa foto, nombre común y datos de iNaturalist de las especies de los
 * departamentos prioritarios que llegaron solo con la taxonomía de GBIF.
 * Corre por lotes pequeños mientras el servidor está encendido.
 */
class EnrichRegionSpeciesCommand extends Command
{
    protected $signature = 'regions:enrich {--limit=20 : Especies a encolar}';

    protected $description = 'Enriquece por lotes las especies de los departamentos prioritarios';

    public function handle(): int
    {
        // No se acumula trabajo si la cola de sincronización va atrasada.
        if (Queue::size('species-sync') > 50) {
            $this->info('La cola species-sync aún tiene trabajo; no se encola más.');

            return self::SUCCESS;
        }

        $names = Taxa::query()
            ->whereHas('regions', fn ($query) => $query->whereIn('region_code', config('regions.priority', [])))
            ->where('sync_status', 'pending')
            ->orderByDesc(
                \App\Models\RegionSpecies::query()
                    ->selectRaw('MAX(occurrences)')
                    ->whereColumn('region_species.taxon_id', 'taxa.id')
            )
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('scientific_name');

        $names->each(fn (string $name) => EnrichSpeciesJob::dispatch($name));
        $this->info("Encoladas {$names->count()} especies.");

        return self::SUCCESS;
    }
}
