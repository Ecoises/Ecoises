<?php

namespace App\Models;

use App\Services\Biodiversity\SpeciesMerger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Taxa extends Model
{
    use HasFactory;

    protected $table = 'taxa';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'scientific_name',
        'common_name',
        'kingdom',
        'phylum',
        'class',
        'order_name',
        'family',
        'genus',
        'species',
        'conservation_status',
        'conservation_status_source',
        'conservation_status_scope',
        'conservation_status_authority',
        'conservation_status_url',
        'conservation_status_synced_at',
        // Lista Roja de la UICN (vía GBIF)
        'iucn_category',
        'iucn_taxon_id',
        'iucn_synced_at',
        'is_native',
        'is_endemic',
        'is_introduced',
        'observation_count',
        'last_observed_at',
        // Trazabilidad local del inventario
        'taxon_author',
        'inventory_author',
        'local_records_count',
        'attribution',
        // Sincronización con APIs externas
        'last_synced_at',
        'sync_status',
        'sync_attempts',
        'gbif_taxon_key',
        'inat_taxon_id',
    ];
    
    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_native' => 'boolean',
        'is_endemic' => 'boolean',
        'is_introduced' => 'boolean',
        'last_observed_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'conservation_status_synced_at' => 'datetime',
        'iucn_synced_at' => 'datetime',
    ];

    // Relaciones
    
    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class, 'taxon_id');
    }
    
    public function apiReferences(): HasMany
    {
        return $this->hasMany(TaxonApiReference::class, 'taxon_id');
    }
    
    public function ecologyText(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SpeciesEcologyText::class, 'taxon_id');
    }

    public function regions(): HasMany
    {
        return $this->hasMany(RegionSpecies::class, 'taxon_id');
    }

    /**
     * Primero las especies de los departamentos prioritarios
     * (config regions.priority); el resto conserva el orden que siga.
     */
    public function scopePriorityRegionsFirst(Builder $query): Builder
    {
        $codes = config('regions.priority', []);
        if ($codes === []) {
            return $query;
        }

        return $query->orderByDesc(
            RegionSpecies::query()
                ->selectRaw('1')
                ->whereColumn('region_species.taxon_id', 'taxa.id')
                ->whereIn('region_code', $codes)
                ->limit(1)
        );
    }

    public function identifications(): HasMany
    {
        return $this->hasMany(Identification::class, 'taxon_id');
    }

    /**
     * El nombre científico se guarda siempre sin autor ("Quiscalus lugubris",
     * no "Quiscalus lugubris Swainson, 1838"); el autor va a `taxon_author`.
     * Así las búsquedas de fotos y nombres en iNaturalist encuentran la especie.
     */
    public function setScientificNameAttribute(?string $value): void
    {
        if ($value === null) {
            $this->attributes['scientific_name'] = null;

            return;
        }

        $this->attributes['scientific_name'] = SpeciesMerger::stripAuthorship($value);

        $author = SpeciesMerger::authorship($value);
        if ($author && empty($this->attributes['taxon_author'])) {
            $this->attributes['taxon_author'] = mb_substr($author, 0, 255);
        }
    }

    /**
     * Accessor para datos enriquecidos (une essentials + API)
     */
   public function getEnrichedDataAttribute(): array
{
    $enriched = $this->toArray();
    
    // Usamos la propiedad (colección eager loaded) en vez del método (query)
    // para aprovechar el eager loading del Service
    $ref = $this->apiReferences->firstWhere('api_source', 'inaturalist');
    $gbifRef = $this->apiReferences->firstWhere('api_source', 'gbif');
    $eolRef = $this->apiReferences->firstWhere('api_source', 'eol');
    $gbifPhoto = collect($gbifRef?->data['media'] ?? [])
        ->map(fn ($media) => is_array($media) ? ($media['identifier'] ?? null) : null)
        ->filter()
        ->first();
    if ($ref && $ref->data) {
        $apiData = $ref->data;
        $fallbackPhoto = $eolRef?->data['default_photo'] ?? ($gbifPhoto ? ['url' => $gbifPhoto] : null);
        $defaultPhoto = !empty($apiData['default_photo']) ? $apiData['default_photo'] : $fallbackPhoto;
        $enriched = array_merge($enriched, [
            'rank' => $apiData['rank'] ?? null,
            'wikipedia_url' => $apiData['wikipedia_url'] ?? null,
            'wikipedia_summary' => $apiData['wikipedia_summary'] ?? null, // ✅ AGREGADO: Resumen
            'default_photo' => $defaultPhoto,
            'observations_count_api' => $apiData['observations_count'] ?? 0,
            'ancestry_full' => $apiData['ancestry'] ?? null,
            'gallery' => !empty($apiData['gallery']) ? $apiData['gallery'] : ($fallbackPhoto ? [$fallbackPhoto] : []),
            'ancestors' => $apiData['ancestors'] ?? [], // ✅ AGREGADO: Ancestros completos
            'conservation_status_details' => $apiData['conservation_status'] ?? null, // ✅ AGREGADO: Detalles de conservación
        ]);

        // Estatus de establecimiento (nativa/endémica/introducida) según iNaturalist
        $establishmentData = app(\App\Services\Biodiversity\EstablishmentStatusResolver::class)->resolve($apiData);
        $enriched['is_native'] = $establishmentData['is_native'];
        $enriched['is_endemic'] = $establishmentData['is_endemic'];
        $enriched['is_introduced'] = $establishmentData['is_introduced'];
        $enriched['establishment_status_colombia'] = $establishmentData['status'];  // Para frontend
    }

    if (!$ref) {
        $fallbackPhoto = $eolRef?->data['default_photo'] ?? ($gbifPhoto ? ['url' => $gbifPhoto] : null);
        if ($fallbackPhoto) {
            $enriched['default_photo'] = $fallbackPhoto;
            $enriched['gallery'] = [$fallbackPhoto];
        }
    }

    // La foto subida a mano por el equipo manda sobre cualquier fuente externa.
    $manualPhoto = $this->apiReferences->firstWhere('api_source', 'manual')?->data['default_photo'] ?? null;
    if ($manualPhoto) {
        $enriched['default_photo'] = $manualPhoto;
        $enriched['gallery'] = array_values(array_merge([$manualPhoto], $enriched['gallery'] ?? []));
    }

    // Asegurar que los campos locales de trazabilidad siempre estén presentes
    $enriched['taxon_author']        = $enriched['taxon_author'] ?? null;
    $enriched['inventory_author']    = $enriched['inventory_author'] ?? null;
    $enriched['local_records_count'] = $enriched['local_records_count'] ?? 0;
    $enriched['attribution']         = $enriched['attribution'] ?? null;
    $enriched['inaturalist_id']      = $ref && is_numeric($ref->external_id) ? (int)$ref->external_id : ($ref->external_id ?? null);
    $enriched['ecology_profile']     = $eolRef?->data;

    return $enriched;
}
}
