<?php

namespace App\Console\Commands;

use App\Models\Taxa;
use App\Models\TaxonApiReference;
use App\Services\Biodiversity\EstablishmentStatusResolver;
use App\Services\Biodiversity\SpeciesMerger;
use App\Services\ExternalApi\INaturalistService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Especies enlazadas con otra especie de iNaturalist (la búsqueda por texto
 * devolvía primero otro taxón: "Molossus molossus" → una culebra). Las vuelve
 * a buscar por nombre exacto o sinónimo y reemplaza la referencia de
 * iNaturalist (foto, galería, nombre común, origen). Si iNaturalist no tiene
 * ese nombre, quita la referencia equivocada para que no se muestre.
 */
class FixInaturalistMatchesCommand extends Command
{
    protected $signature = 'taxa:fix-inat-matches {--dry-run : Solo muestra lo que cambiaría}';

    protected $description = 'Corrige las especies enlazadas con otra especie de iNaturalist';

    public function handle(INaturalistService $inat, EstablishmentStatusResolver $establishment): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $fixed = $removed = 0;

        foreach ($this->mismatched() as $taxon) {
            $reference = $taxon->apiReferences->firstWhere('api_source', 'inaturalist');
            $wrong = $reference->data['scientific_name'] ?? '?';
            $commonIsWrong = $this->wrongCommonName($taxon);

            $results = $inat->searchTaxon($taxon->scientific_name, ['per_page' => 30]);
            $match = ($results['success'] ?? false) ? SpeciesMerger::pickInatMatch($results['data'], $taxon->scientific_name) : null;

            if ($match) {
                $this->line("✔ {$taxon->scientific_name}: {$wrong} → {$match['scientific_name']} ({$match['id']})");
                $fixed++;
                if ($dryRun) {
                    continue;
                }

                DB::transaction(function () use ($taxon, $reference, $match, $establishment, $commonIsWrong) {
                    $reference->update([
                        'external_id' => (string) $match['id'],
                        'api_url' => "https://www.inaturalist.org/taxa/{$match['id']}",
                        'data' => $match,
                        'last_verified_at' => now(),
                    ]);

                    $flags = $establishment->resolve($match);
                    $common = $match['preferred_common_name'] ?? $match['common_name'] ?? null;
                    $taxon->forceFill(array_filter([
                        'inat_taxon_id' => (string) $match['id'],
                        'common_name' => $commonIsWrong ? $common : $taxon->common_name,
                        'is_native' => $flags['status'] !== 'unknown' ? $flags['is_native'] : null,
                        'is_endemic' => $flags['status'] !== 'unknown' ? $flags['is_endemic'] : null,
                        'is_introduced' => $flags['status'] !== 'unknown' ? $flags['is_introduced'] : null,
                    ], fn ($value) => $value !== null))->save();
                });

                continue;
            }

            $this->warn("✖ {$taxon->scientific_name}: {$wrong} no corresponde y iNaturalist no tiene ese nombre; se quita la referencia.");
            $removed++;
            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($taxon, $reference, $commonIsWrong) {
                $reference->delete();
                $taxon->forceFill([
                    'inat_taxon_id' => null,
                    'common_name' => $commonIsWrong ? null : $taxon->common_name,
                ])->save();
            });
        }

        $this->info(($dryRun ? '[Simulación] ' : '')."Corregidas: {$fixed}. Referencias equivocadas quitadas: {$removed}.");

        return self::SUCCESS;
    }

    /**
     * Especies cuya referencia de iNaturalist es de otro género y otro epíteto
     * (los cambios de género de un sinónimo, como Ardea ibis por Bubulcus ibis, no cuentan).
     */
    private function mismatched()
    {
        return Taxa::query()
            ->with(['apiReferences' => fn ($query) => $query->where('api_source', 'inaturalist')])
            ->whereHas('apiReferences', fn ($query) => $query
                ->where('api_source', 'inaturalist')
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.scientific_name')) IS NOT NULL")
                ->whereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(data, '$.scientific_name'))) <> LOWER(taxa.scientific_name)")
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.scientific_name')) NOT LIKE CONCAT(COALESCE(taxa.genus, SUBSTRING_INDEX(taxa.scientific_name, ' ', 1)), '%')")
                ->whereRaw("(taxa.specific_epithet IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(data, '$.scientific_name')) NOT LIKE CONCAT('% ', LEFT(taxa.specific_epithet, 4), '%'))"))
            ->orderBy('scientific_name')
            ->get();
    }

    /** El nombre común vino de la especie equivocada (coincide con el de aquella en iNaturalist). */
    private function wrongCommonName(Taxa $taxon): bool
    {
        $wrongCommon = TaxonApiReference::query()
            ->where('taxon_id', $taxon->id)
            ->where('api_source', 'inaturalist')
            ->value(DB::raw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data, '$.common_name')), JSON_UNQUOTE(JSON_EXTRACT(data, '$.preferred_common_name')))"));

        return blank($taxon->common_name)
            || ($wrongCommon && mb_strtolower($wrongCommon) === mb_strtolower((string) $taxon->common_name));
    }
}
