<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SiteSpecies;
use App\Models\TaxonApiReference;
use App\Services\Biodiversity\ConservationLabelService;
use App\Services\Biodiversity\GroupPhotoService;
use App\Services\Biodiversity\ManualPhotoService;
use App\Services\PilotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Configuración pública de la app (modo piloto) y especies registradas en una sede.
 */
class SiteController extends Controller
{
    public function __construct(
        private readonly PilotService $pilot,
        private readonly ConservationLabelService $labels,
        private readonly ManualPhotoService $manualPhotos,
        private readonly GroupPhotoService $groupPhotos,
    ) {}

    /** GET /app-config — lo que la app necesita al arrancar. */
    public function config(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ['pilot' => $this->pilot->present()],
        ]);
    }

    /**
     * GET /sites/{slug}/species — lista de especies registradas en la sede
     * (inventarios y semilleros), una tarjeta por especie.
     */
    public function species(string $slug, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'group' => 'sometimes|nullable|string|max:80',
            'q' => 'sometimes|nullable|string|max:120',
        ]);

        $site = Site::where('slug', $slug)->where('is_active', true)->firstOrFail();

        $records = SiteSpecies::query()
            ->approved()
            ->where('site_id', $site->id)
            ->when($validated['group'] ?? null, fn ($query, string $group) => $query->where('research_group', $group))
            ->when($validated['q'] ?? null, fn ($query, string $q) => $query->whereHas('taxon', fn ($taxa) => $taxa
                ->where('scientific_name', 'like', "%{$q}%")->orWhere('common_name', 'like', "%{$q}%")))
            ->with(['taxon' => fn ($query) => $query->select([
                'id', 'scientific_name', 'common_name', 'class', 'family', 'genus', 'gbif_taxon_key',
                'iucn_category', 'iucn_taxon_id', 'is_native', 'is_endemic', 'is_introduced',
            ])->addSelect(['photo' => TaxonApiReference::query()
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.default_photo.medium_url'))")
                ->whereColumn('taxon_id', 'taxa.id')
                ->where('api_source', 'inaturalist')
                ->limit(1)])])
            ->get();

        $byTaxon = $records->groupBy('taxon_id');
        $taxa = $records->pluck('taxon')->unique('id')->values();
        $labels = $this->labels->labelsForMany($taxa);

        $cards = $taxa->map(fn ($taxon) => [
            'id' => $taxon->id,
            'scientific_name' => $taxon->scientific_name,
            'common_name' => $taxon->common_name,
            'group' => $taxon->class,
            'genus' => $taxon->genus,
            'family' => $taxon->family,
            'default_photo' => $taxon->photo ? ['url' => $taxon->photo] : null,
            'conservation_status' => ($labels[$taxon->id]['national'] ?? $labels[$taxon->id]['global'] ?? null)['code'] ?? null,
            'origin' => $labels[$taxon->id]['origin']['status'] ?? null,
            'site_records' => $this->summarize($byTaxon->get($taxon->id, collect())),
        ])->sortBy('scientific_name')->values()->all();

        $cards = $this->groupPhotos->fillCards($this->manualPhotos->overrideCards($cards));

        return response()->json([
            'success' => true,
            'data' => $cards,
            'meta' => [
                'site' => $site->only(['slug', 'name', 'latitude', 'longitude', 'radius_km']),
                'groups' => SiteSpecies::approved()->where('site_id', $site->id)->whereNotNull('research_group')
                    ->distinct()->orderBy('research_group')->pluck('research_group'),
                'total' => count($cards),
            ],
        ]);
    }

    /** @param  Collection<int, SiteSpecies>  $records */
    private function summarize(Collection $records): array
    {
        return [
            'groups' => $records->pluck('research_group')->filter()->unique()->values(),
            'records' => $records->sum('individual_count') ?: null,
            'last_recorded' => $records->pluck('event_date')->filter()->sortDesc()->first(),
        ];
    }
}
