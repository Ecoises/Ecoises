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
    /**
     * Columnas con nombres de Darwin Core / GBIF. La conservación y el origen
     * oficiales viven en colombia_species_lists (ConservationLabelService);
     * las listas locales de cada sede, en site_species.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        // Identidad del nombre (dwc:scientificName sin autor, dwc:taxonRank…)
        'scientific_name',
        'scientific_name_authorship',
        'taxon_rank',
        'taxonomic_status',
        'common_name',
        // Clasificación superior
        'kingdom',
        'phylum',
        'class',
        'order_name',
        'family',
        'genus',
        'specific_epithet',
        'infraspecific_epithet',
        // Identificadores externos
        'gbif_taxon_key',
        'accepted_gbif_taxon_key',
        'inat_taxon_id',
        // Lista Roja de la UICN (vía GBIF)
        'iucn_category',
        'iucn_taxon_id',
        'iucn_synced_at',
        // Origen en Colombia (iNaturalist; las listas oficiales mandan)
        'is_native',
        'is_endemic',
        'is_introduced',
        'inat_observations_count',
        // Sincronización con APIs externas
        'last_synced_at',
        'sync_status',
        'sync_attempts',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'gbif_taxon_key' => 'string',
        'accepted_gbif_taxon_key' => 'string',
        'inat_taxon_id' => 'string',
        'is_native' => 'boolean',
        'is_endemic' => 'boolean',
        'is_introduced' => 'boolean',
        'inat_observations_count' => 'integer',
        'last_synced_at' => 'datetime',
        'iucn_synced_at' => 'datetime',
    ];

    /**
     * La clave de GBIF es única: si al guardar ya la tiene otra especie (un
     * sinónimo o una grafía vieja del mismo taxón), esta queda apuntando a
     * aquella como nombre aceptado en vez de fallar.
     */
    protected static function booted(): void
    {
        static::saving(function (Taxa $taxon): void {
            if (! $taxon->isDirty('gbif_taxon_key') || blank($taxon->gbif_taxon_key)) {
                return;
            }

            $taken = static::query()
                ->where('gbif_taxon_key', $taxon->gbif_taxon_key)
                ->when($taxon->exists, fn (Builder $query) => $query->whereKeyNot($taxon->getKey()))
                ->exists();

            if ($taken) {
                $taxon->accepted_gbif_taxon_key = $taxon->gbif_taxon_key;
                $taxon->gbif_taxon_key = $taxon->getOriginal('gbif_taxon_key');
            }
        });
    }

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

    /** Registros de la especie en las listas de sitios (sedes, reservas). */
    public function siteRecords(): HasMany
    {
        return $this->hasMany(SiteSpecies::class, 'taxon_id');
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

    /**
     * El nombre científico se guarda siempre sin autor ("Quiscalus lugubris",
     * no "Quiscalus lugubris Swainson, 1838"); el autor va a `scientific_name_authorship`
     * y los epítetos se derivan del propio nombre.
     * Así las búsquedas de fotos y nombres en iNaturalist encuentran la especie.
     */
    public function setScientificNameAttribute(?string $value): void
    {
        if ($value === null) {
            $this->attributes['scientific_name'] = null;

            return;
        }

        $name = SpeciesMerger::stripAuthorship($value);
        $this->attributes['scientific_name'] = $name;

        $author = SpeciesMerger::authorship($value);
        if ($author && empty($this->attributes['scientific_name_authorship'])) {
            $this->attributes['scientific_name_authorship'] = mb_substr($author, 0, 255);
        }

        $words = preg_split('/\s+/', trim($name)) ?: [];
        $isEpithet = fn (?string $word): bool => $word !== null && preg_match('/^[a-z][a-z-]+$/u', $word) === 1
            && ! in_array($word, ['cf', 'aff', 'sp', 'spp'], true);
        $this->attributes['specific_epithet'] = $isEpithet($words[1] ?? null) ? $words[1] : null;
        $this->attributes['infraspecific_epithet'] = $this->attributes['specific_epithet'] && $isEpithet($words[2] ?? null) ? $words[2] : null;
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

    $enriched['scientific_name_authorship'] = $enriched['scientific_name_authorship'] ?? null;
    $enriched['inaturalist_id']      = $ref && is_numeric($ref->external_id) ? (int)$ref->external_id : ($ref->external_id ?? null);
    $enriched['ecology_profile']     = $eolRef?->data;

    return $enriched;
}
}
