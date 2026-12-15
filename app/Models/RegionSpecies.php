<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegionSpecies extends Model
{
    protected $fillable = ['region_code', 'gbif_taxon_key', 'taxon_id', 'occurrences'];

    protected $casts = [
        'occurrences' => 'integer',
    ];

    public function taxon(): BelongsTo
    {
        return $this->belongsTo(Taxa::class, 'taxon_id');
    }

    public function scopeInRegions(Builder $query, array $codes): Builder
    {
        return $query->whereIn('region_code', $codes);
    }

    public static function regionName(string $code): string
    {
        // Los códigos GADM llevan punto (COL.12_2): no sirve la notación de puntos de config().
        return config('regions.departments')[$code]['name'] ?? $code;
    }
}
