<?php

namespace App\Services\Biodiversity;

use App\Jobs\EnrichSpeciesJob;
use App\Models\SiteSpecies;
use App\Models\Taxa;
use App\Services\ExternalApi\GbifService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Empareja los nombres de una lista de sede (semilleros, inventarios) con el
 * Backbone Taxonomy de GBIF y los enlaza al catálogo.
 *
 *  - Si el nombre ya está en el catálogo, se enlaza directo.
 *  - Si GBIF lo reconoce con seguridad (EXACT, confianza ≥ 90, rango especie o
 *    inferior) se enlaza; los sinónimos van a su nombre aceptado. Si la especie
 *    no estaba en el catálogo se crea con la taxonomía de GBIF y se encola su
 *    enriquecimiento (foto, nombre común), igual que hace regions:import.
 *  - Lo demás (FUZZY, HIGHERRANK, NONE) queda "pendiente" para revisarlo en el panel.
 */
class SiteChecklistService
{
    private const MATCH_URL = 'https://api.gbif.org/v1/species/match';

    private const SPECIES_RANKS = ['SPECIES', 'SUBSPECIES', 'VARIETY', 'FORM'];

    public function __construct(
        private readonly GbifService $gbif,
        private readonly ExplorerService $explorer,
    ) {}

    /**
     * @param  array{kingdom?: ?string, class?: ?string, family?: ?string}  $hints
     * @return array{taxon: ?Taxa, gbif_taxon_key: ?string, match_type: string, match_confidence: ?int, review_status: string}
     */
    public function match(string $verbatimName, array $hints = []): array
    {
        $name = SpeciesMerger::stripAuthorship(trim(preg_replace('/\s+/', ' ', $verbatimName)));

        $local = Taxa::where('scientific_name', $name)->first();
        if ($local) {
            return $this->result($local, 'EXACT', 100, SiteSpecies::REVIEW_APPROVED);
        }

        $match = $this->gbifMatch($name, $hints);
        $type = $match['matchType'] ?? 'NONE';
        $confidence = isset($match['confidence']) ? (int) $match['confidence'] : null;
        $key = ($match['status'] ?? null) === 'SYNONYM'
            ? ($match['acceptedUsageKey'] ?? $match['usageKey'] ?? null)
            : ($match['usageKey'] ?? null);

        $sure = $type === 'EXACT' && $confidence >= 90 && in_array($match['rank'] ?? null, self::SPECIES_RANKS, true);
        if (! $sure || ! $key) {
            return [
                'taxon' => null,
                'gbif_taxon_key' => $key ? (string) $key : null,
                'match_type' => $type,
                'match_confidence' => $confidence,
                'review_status' => SiteSpecies::REVIEW_PENDING,
            ];
        }

        $taxon = $this->findOrCreateTaxon((string) $key);

        return $taxon
            ? $this->result($taxon, $type, $confidence, SiteSpecies::REVIEW_APPROVED)
            : ['taxon' => null, 'gbif_taxon_key' => (string) $key, 'match_type' => $type, 'match_confidence' => $confidence, 'review_status' => SiteSpecies::REVIEW_PENDING];
    }

    /** Enlaza a mano una fila pendiente con una especie del catálogo. */
    public function approve(SiteSpecies $record, Taxa $taxon): void
    {
        $record->update([
            'taxon_id' => $taxon->id,
            'gbif_taxon_key' => $taxon->gbif_taxon_key ?? $record->gbif_taxon_key,
            'review_status' => SiteSpecies::REVIEW_APPROVED,
        ]);
    }

    private function findOrCreateTaxon(string $key): ?Taxa
    {
        $existing = Taxa::where('gbif_taxon_key', $key)->orWhere('accepted_gbif_taxon_key', $key)
            ->orderByRaw('gbif_taxon_key = ? DESC', [$key])->first();
        if ($existing) {
            return $existing;
        }

        $details = $this->gbif->getSpeciesDetailsBatch([$key]);
        $taxon = $this->explorer->persistGbifTaxa(collect([['species_key' => $key]]), $details)->get($key);

        if ($taxon && $taxon->wasRecentlyCreated) {
            EnrichSpeciesJob::dispatch($taxon->scientific_name);
        }

        return $taxon;
    }

    private function gbifMatch(string $name, array $hints): array
    {
        try {
            $response = Http::timeout(20)->retry(2, 500, throw: false)->get(self::MATCH_URL, array_filter([
                'name' => $name,
                'kingdom' => $hints['kingdom'] ?? null,
                'class' => $hints['class'] ?? null,
                'family' => $hints['family'] ?? null,
                'strict' => 'false',
            ]));

            return $response->successful() ? (array) $response->json() : [];
        } catch (\Throwable $e) {
            Log::warning("GBIF species/match falló para {$name}: {$e->getMessage()}");

            return [];
        }
    }

    private function result(Taxa $taxon, string $type, ?int $confidence, string $status): array
    {
        return [
            'taxon' => $taxon,
            'gbif_taxon_key' => $taxon->gbif_taxon_key ? (string) $taxon->gbif_taxon_key : null,
            'match_type' => $type,
            'match_confidence' => $confidence,
            'review_status' => $status,
        ];
    }
}
