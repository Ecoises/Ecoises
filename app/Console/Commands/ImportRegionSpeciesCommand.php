<?php

namespace App\Console\Commands;

use App\Models\RegionSpecies;
use App\Services\Biodiversity\RegionSpeciesService;
use Illuminate\Console\Command;

/**
 * Importa de GBIF las especies de los departamentos de evaluación.
 * Sin argumento importa los prioritarios (config regions.priority).
 */
class ImportRegionSpeciesCommand extends Command
{
    protected $signature = 'regions:import
        {region?* : Códigos GADM, por ejemplo COL.12_2 (Cesar)}
        {--all : Los nueve departamentos de las sedes}';

    protected $description = 'Importa desde GBIF las especies registradas en cada departamento';

    public function handle(RegionSpeciesService $regions): int
    {
        $codes = $this->option('all')
            ? array_keys(config('regions.departments'))
            : ($this->argument('region') ?: config('regions.priority'));

        foreach ($codes as $code) {
            $this->info('Importando '.RegionSpecies::regionName($code)." ({$code})…");
            $bar = $this->output->createProgressBar();
            $result = $regions->import($code, fn (int $step) => $bar->advance($step));
            $bar->finish();
            $this->newLine();
            $this->line("  {$result['species']} especies: {$result['linked']} ya estaban en el catálogo, {$result['created']} agregadas.");
        }

        return self::SUCCESS;
    }
}
