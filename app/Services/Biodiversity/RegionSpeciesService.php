<?php

namespace App\Services\Biodiversity;

use App\Models\RegionSpecies;
use App\Models\Taxa;
use App\Services\ExternalApi\GbifService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importa desde GBIF las especies registradas en un departamento y las enlaza
 * con el catálogo; las que aún no existen se crean con su taxonomía de GBIF
 * (la foto y el nombre común llegan después con EnrichSpeciesJob).
 */
class RegionSpeciesService
{
    private const DETAILS_CHUNK = 50;

    public function __construct(
        private readonly GbifService $gbif,
        private readonly ExplorerService $explorer,
    ) {}

    /**
     * @return array{species: int, linked: int, created: int}
     */
    public function import(string $regionCode, ?callable $progress = null): array
    {
        $response = $this->gbif->searchSpeciesByDepartment($regionCode);
        if (! ($response['success'] ?? false)) {
            throw new RuntimeException('GBIF no respondió: '.($response['error']['message'] ?? 'error desconocido'));
        }

        $buckets = collect($response['data']['buckets'] ?? [])
            ->filter(fn (array $bucket) => filled($bucket['species_key'] ?? null))
            ->keyBy(fn (array $bucket) => (string) $bucket['species_key']);

        $now = now();
        foreach ($buckets->chunk(500) as $chunk) {
            RegionSpecies::upsert(
                $chunk->map(fn (array $bucket, string $key) => [
                    'region_code' => $regionCode,
                    'gbif_taxon_key' => $key,
                    'occurrences' => (int) ($bucket['occurrence_count'] ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all(),
                ['region_code', 'gbif_taxon_key'],
                ['occurrences', 'updated_at'],
            );
        }

        $linked = $this->linkKnownTaxa($regionCode);

        // Especies que el catálogo aún no tiene: se crean con la taxonomía de GBIF.
        $missing = RegionSpecies::query()
            ->where('region_code', $regionCode)
            ->whereNull('taxon_id')
            ->orderByDesc('occurrences')
            ->pluck('gbif_taxon_key');

        $created = 0;
        foreach ($missing->chunk(self::DETAILS_CHUNK) as $keys) {
            $details = $this->gbif->getSpeciesDetailsBatch($keys->all());
            $taxa = $this->explorer->persistGbifTaxa(
                $keys->map(fn (string $key) => ['species_key' => $key]),
                $details,
            );
            foreach ($taxa as $key => $taxon) {
                RegionSpecies::query()
                    ->where('region_code', $regionCode)
                    ->where('gbif_taxon_key', $key)
                    ->update(['taxon_id' => $taxon->id]);
                $created++;
            }
            $progress && $progress($keys->count());
        }

        return ['species' => $buckets->count(), 'linked' => $linked, 'created' => $created];
    }

    /** Enlaza las filas del departamento con las especies que ya tienen clave de GBIF. */
    public function linkKnownTaxa(string $regionCode): int
    {
        return DB::table('region_species')
            ->where('region_code', $regionCode)
            ->whereNull('taxon_id')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('taxa')->whereColumn('taxa.gbif_taxon_key', 'region_species.gbif_taxon_key'))
            ->update([
                'taxon_id' => DB::raw('(SELECT taxa.id FROM taxa WHERE taxa.gbif_taxon_key = region_species.gbif_taxon_key LIMIT 1)'),
            ]);
    }

    /**
     * Cobertura de la información de un departamento.
     *
     * @return array<string, int>
     */
    public function coverage(string $regionCode): array
    {
        $base = fn () => Taxa::query()->whereIn('id', RegionSpecies::query()->where('region_code', $regionCode)->whereNotNull('taxon_id')->select('taxon_id'));
        $reference = fn (string $source) => fn ($query) => $query->where('api_source', $source);

        return [
            'total' => RegionSpecies::query()->where('region_code', $regionCode)->count(),
            'in_catalog' => $base()->count(),
            // JSON_TYPE evita contar como foto un "default_photo": null.
            'photo' => $base()->whereHas('apiReferences', fn ($query) => $query->whereIn('api_source', ['inaturalist', ManualPhotoService::SOURCE])->whereRaw("JSON_TYPE(JSON_EXTRACT(data, '$.default_photo')) = 'OBJECT'"))->count(),
            'manual_photo' => $base()->whereHas('apiReferences', $reference(ManualPhotoService::SOURCE))->count(),
            'gallery' => $base()->whereHas('apiReferences', fn ($query) => $query->where('api_source', 'inaturalist')->whereRaw("JSON_LENGTH(JSON_EXTRACT(data, '$.gallery')) > 0"))->count(),
            'interactions' => $base()->whereHas('apiReferences', $reference('globi'))->count(),
            'own_text' => $base()->whereHas('ecologyText', fn ($query) => $query->where('status', '!=', 'rejected'))->count(),
            'group_text' => $base()->whereDoesntHave('ecologyText')->where(fn ($query) => $query
                ->whereIn('genus', DB::table('group_ecology_texts')->where('rank', 'genus')->where('status', '!=', 'rejected')->select('name'))
                ->orWhereIn('family', DB::table('group_ecology_texts')->where('rank', 'family')->where('status', '!=', 'rejected')->select('name')))->count(),
            'reviewed' => $base()->whereHas('ecologyText', fn ($query) => $query->where('status', 'reviewed'))->count(),
        ];
    }
}
