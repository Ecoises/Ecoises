<?php

namespace App\Services\Biodiversity;

use App\Models\Taxa;
use App\Models\TaxonApiReference;
use Illuminate\Support\Facades\Storage;

/**
 * Fotos de especies subidas a mano por el equipo desde el panel. Se guardan
 * como referencia `manual` y tienen prioridad sobre iNaturalist, EOL, GBIF y
 * la foto del género o la familia.
 */
class ManualPhotoService
{
    public const SOURCE = 'manual';

    public const LICENSES = [
        'CC-BY' => 'CC BY (atribución)',
        'CC-BY-SA' => 'CC BY-SA (atribución, compartir igual)',
        'CC-BY-NC' => 'CC BY-NC (atribución, no comercial)',
        'CC0' => 'CC0 (dominio público)',
        'permission' => 'Todos los derechos reservados, con permiso del autor',
    ];

    public function save(Taxa $taxon, string $path, string $author, string $license, ?string $sourceUrl = null): TaxonApiReference
    {
        $previous = $this->reference($taxon)?->data['path'] ?? null;
        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        $url = Storage::disk('public')->url($path);

        return TaxonApiReference::updateOrCreate(
            ['taxon_id' => $taxon->id, 'api_source' => self::SOURCE],
            [
                'external_id' => (string) $taxon->id,
                'is_primary' => true,
                'last_verified_at' => now(),
                'data' => [
                    'path' => $path,
                    'author' => $author,
                    'license_code' => $license,
                    'source_url' => $sourceUrl,
                    'uploaded_by' => auth()->id(),
                    'default_photo' => [
                        'url' => $url,
                        'medium_url' => $url,
                        'square_url' => $url,
                        'large_url' => $url,
                        'attribution' => $this->attribution($author, $license),
                        'license_code' => $license,
                        'source_url' => $sourceUrl,
                        'manual' => true,
                    ],
                ],
            ],
        );
    }

    public function remove(Taxa $taxon): void
    {
        $reference = $this->reference($taxon);
        if (! $reference) {
            return;
        }

        if ($path = $reference->data['path'] ?? null) {
            Storage::disk('public')->delete($path);
        }
        $reference->delete();
    }

    /** Foto manual de la especie, usando las referencias ya cargadas si las hay. */
    public function photoFor(Taxa $taxon): ?array
    {
        return $this->reference($taxon)?->data['default_photo'] ?? null;
    }

    /**
     * Pone la foto manual en las tarjetas del explorador que la tengan
     * (una sola consulta para toda la página).
     */
    public function overrideCards(array $cards): array
    {
        $ids = array_filter(array_column($cards, 'id'));
        if ($ids === []) {
            return $cards;
        }

        $photos = TaxonApiReference::query()
            ->where('api_source', self::SOURCE)
            ->whereIn('taxon_id', $ids)
            ->get(['taxon_id', 'data'])
            ->mapWithKeys(fn (TaxonApiReference $reference) => [$reference->taxon_id => $reference->data['default_photo'] ?? null])
            ->filter();

        return array_map(function (array $card) use ($photos) {
            $photo = $photos->get($card['id'] ?? null);
            if ($photo) {
                $card['default_photo'] = ['url' => $photo['medium_url'], 'attribution' => $photo['attribution']];
                unset($card['photo_scope'], $card['photo_pending']);
            }

            return $card;
        }, $cards);
    }

    public function attribution(string $author, string $license): string
    {
        $label = match ($license) {
            'permission' => 'todos los derechos reservados, usada con permiso',
            default => str_replace('-', ' ', $license),
        };

        return "(c) {$author}, {$label}";
    }

    private function reference(Taxa $taxon): ?TaxonApiReference
    {
        return $taxon->relationLoaded('apiReferences')
            ? $taxon->apiReferences->firstWhere('api_source', self::SOURCE)
            : $taxon->apiReferences()->where('api_source', self::SOURCE)->first();
    }
}
