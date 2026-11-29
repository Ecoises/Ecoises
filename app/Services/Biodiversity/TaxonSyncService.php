<?php

namespace App\Services\Biodiversity;

use App\Models\Taxa;
use App\Models\TaxonApiReference;
use App\Services\ExternalApi\INaturalistService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Escribe en el catálogo local (`taxa` + `taxon_api_references`) los datos
 * que llegan de iNaturalist. Es el único lugar donde un payload de iNaturalist
 * se convierte en un registro local, para que las reglas de procedencia de
 * nombres, estatus y conservación vivan en un solo sitio.
 */
class TaxonSyncService
{
    private const TAXONOMY_FIELDS = [
        'kingdom' => 'kingdom',
        'phylum' => 'phylum',
        'class' => 'class',
        'order' => 'order_name',
        'family' => 'family',
        'genus' => 'genus',
    ];

    public function __construct(
        private readonly INaturalistService $iNaturalist,
        private readonly EstablishmentStatusResolver $establishment,
    ) {}

    /**
     * Descarga un taxón de iNaturalist por su ID externo y lo guarda.
     */
    public function enrichFromINaturalistId(string $externalId): ?Taxa
    {
        $response = $this->iNaturalist->getTaxonById($externalId);

        if (! ($response['success'] ?? false) || empty($response['data'])) {
            return null;
        }

        return $this->saveFromINaturalist($response['data']);
    }

    /**
     * Crea o actualiza un taxón a partir del payload normalizado de iNaturalist.
     */
    public function saveFromINaturalist(array $taxonData): ?Taxa
    {
        $scientificName = $taxonData['scientific_name'] ?? $taxonData['name'] ?? null;
        if (! $scientificName) {
            return null;
        }

        try {
            return DB::transaction(function () use ($scientificName, $taxonData): Taxa {
                $taxon = Taxa::firstOrNew(['scientific_name' => $scientificName]);

                // El nombre del catálogo local es canónico: iNaturalist solo lo completa.
                $commonName = $taxonData['preferred_common_name'] ?? $taxonData['common_names'][0]['name'] ?? null;
                if ($commonName && empty($taxon->common_name)) {
                    $taxon->common_name = $commonName;
                }

                // La taxonomía oficial viene de GBIF (TaxonCatalogService::ensureGbifTaxonomy).
                // iNaturalist solo completa los rangos que aún estén vacíos.
                foreach ($this->extractTaxonomy($taxonData) as $rank => $name) {
                    $field = self::TAXONOMY_FIELDS[$rank] ?? null;
                    if ($name && $field && empty($taxon->{$field})) {
                        $taxon->{$field} = $name;
                    }
                }

                $flags = $this->establishment->resolve($taxonData);
                if ($flags['status'] !== 'unknown') {
                    $taxon->is_native = $flags['is_native'];
                    $taxon->is_endemic = $flags['is_endemic'];
                    $taxon->is_introduced = $flags['is_introduced'];
                }

                $taxon->inat_observations_count = max(
                    (int) ($taxon->inat_observations_count ?? 0),
                    (int) ($taxonData['observations_count'] ?? 0)
                );
                $taxon->save();

                TaxonApiReference::updateOrCreate(
                    ['taxon_id' => $taxon->id, 'api_source' => 'inaturalist'],
                    [
                        'external_id' => $taxonData['id'] ?? null,
                        'api_url' => $taxonData['url'] ?? null,
                        'confidence_score' => 1.0,
                        'is_primary' => true,
                        'last_verified_at' => now(),
                        'data' => $taxonData,
                    ]
                );

                return $taxon->load('apiReferences');
            });
        } catch (\Throwable $e) {
            Log::error('Error guardando taxón de iNaturalist: '.$e->getMessage(), ['scientific_name' => $scientificName]);

            return null;
        }
    }


    /**
     * @return array<string, ?string> rango => nombre
     */
    private function extractTaxonomy(array $taxonData): array
    {
        $taxonomy = [];
        foreach ($taxonData['ancestors'] ?? [] as $ancestor) {
            $taxonomy[strtolower($ancestor['rank'] ?? '')] = $ancestor['name'] ?? null;
        }

        $name = $taxonData['name'] ?? '';
        if (str_contains($name, ' ')) {
            [$taxonomy['genus'], $taxonomy['species']] = explode(' ', $name, 2);
        }

        return $taxonomy;
    }
}
