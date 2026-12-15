<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sitio de estudio (sede universitaria, reserva, parque) con su punto central,
 * el radio para "especies cercanas" y, si se tiene, el polígono del predio.
 */
class Site extends Model
{
    protected $fillable = [
        'slug', 'name', 'short_name', 'institution', 'region_code', 'latitude', 'longitude',
        'radius_km', 'boundary', 'area_ha', 'is_active',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_km' => 'float',
        'area_ha' => 'float',
        'boundary' => 'array',
        'is_active' => 'boolean',
    ];

    public function species(): HasMany
    {
        return $this->hasMany(SiteSpecies::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Distancia en km desde el centro del sitio (fórmula del haversine). */
    public function distanceKm(float $latitude, float $longitude): float
    {
        $toRad = fn (float $degrees): float => $degrees * M_PI / 180;
        $dLat = $toRad($latitude - $this->latitude);
        $dLng = $toRad($longitude - $this->longitude);
        $a = sin($dLat / 2) ** 2 + cos($toRad($this->latitude)) * cos($toRad($latitude)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * ¿El punto cae en el predio? Con polígono se usa el polígono; sin él, el radio.
     */
    public function contains(float $latitude, float $longitude): bool
    {
        $ring = $this->boundary['coordinates'][0] ?? null;
        if (! is_array($ring) || count($ring) < 4) {
            return $this->distanceKm($latitude, $longitude) <= $this->radius_km;
        }

        // Ray casting sobre [lng, lat] (orden GeoJSON).
        $inside = false;
        for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if ((($yi > $latitude) !== ($yj > $latitude))
                && ($longitude < ($xj - $xi) * ($latitude - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** ¿El punto está dentro del radio de "especies cercanas"? */
    public function isNearby(float $latitude, float $longitude): bool
    {
        return $this->distanceKm($latitude, $longitude) <= $this->radius_km;
    }
}
