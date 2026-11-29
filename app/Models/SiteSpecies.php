<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una especie de la lista de un sitio, con los términos de Darwin Core que
 * trae el inventario (recordedBy, eventDate, basisOfRecord, associatedReferences…).
 */
class SiteSpecies extends Model
{
    public const REVIEW_APPROVED = 'approved';
    public const REVIEW_PENDING = 'pending';
    public const REVIEW_REJECTED = 'rejected';

    protected $table = 'site_species';

    protected $fillable = [
        'site_id', 'taxon_id', 'gbif_taxon_key', 'verbatim_scientific_name', 'vernacular_name',
        'research_group', 'recorded_by', 'event_date', 'individual_count', 'basis_of_record',
        'latitude', 'longitude', 'locality', 'reference', 'remarks',
        'match_type', 'match_confidence', 'review_status', 'imported_by',
    ];

    protected $casts = [
        'gbif_taxon_key' => 'string',
        'individual_count' => 'integer',
        'match_confidence' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function taxon(): BelongsTo
    {
        return $this->belongsTo(Taxa::class, 'taxon_id');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('review_status', self::REVIEW_APPROVED)->whereNotNull('taxon_id');
    }
}
