<?php

namespace App\Filament\Widgets\Coverage;

use App\Filament\Pages\EcologyCoverage;
use App\Filament\Resources\Taxas\TaxaResource;
use App\Jobs\EnrichSpeciesJob;
use App\Jobs\FetchSpeciesGalleryJob;
use App\Jobs\GenerateEcologyTextJob;
use App\Models\Taxa;
use App\Services\Biodiversity\EcologyTextService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MissingSpeciesTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    private const HAS_PHOTO = "EXISTS (SELECT 1 FROM taxon_api_references r WHERE r.taxon_id = taxa.id AND r.api_source IN ('inaturalist', 'manual') AND JSON_TYPE(JSON_EXTRACT(r.data, '$.default_photo')) = 'OBJECT')";

    private const HAS_GALLERY = "EXISTS (SELECT 1 FROM taxon_api_references r WHERE r.taxon_id = taxa.id AND r.api_source = 'inaturalist' AND JSON_LENGTH(JSON_EXTRACT(r.data, '$.gallery')) > 0)";

    private const HAS_TEXT = "(EXISTS (SELECT 1 FROM species_ecology_texts t WHERE t.taxon_id = taxa.id AND t.status <> 'rejected')
        OR EXISTS (SELECT 1 FROM group_ecology_texts g WHERE g.status <> 'rejected' AND ((g.rank = 'genus' AND g.name = taxa.genus) OR (g.rank = 'family' AND g.name = taxa.family))))";

    public function getTableHeading(): string
    {
        return 'Especies de '.EcologyCoverage::regionLabel($this->pageFilters).' con información pendiente';
    }

    public function table(Table $table): Table
    {
        $code = EcologyCoverage::selectedRegion($this->pageFilters);

        return $table
            ->query(fn (): Builder => Taxa::query()
                ->join('region_species', 'region_species.taxon_id', '=', 'taxa.id')
                ->where('region_species.region_code', $code)
                ->select('taxa.*', 'region_species.occurrences')
                ->selectRaw(self::HAS_PHOTO.' AS has_photo')
                ->selectRaw(self::HAS_GALLERY.' AS has_gallery')
                ->selectRaw(self::HAS_TEXT.' AS has_text')
                ->selectSub(fn ($query) => $query->from('taxon_api_references')
                    ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.default_photo.square_url'))")
                    ->whereColumn('taxon_id', 'taxa.id')
                    ->where('api_source', 'inaturalist')
                    ->limit(1), 'photo_url'))
            ->columns([
                ImageColumn::make('photo_url')->label('')->circular()->imageSize(36),
                TextColumn::make('scientific_name')
                    ->label('Especie')
                    ->description(fn (Taxa $record): ?string => $record->common_name)
                    ->extraAttributes(['class' => 'italic'])
                    ->url(fn (Taxa $record): string => TaxaResource::getUrl('view', ['record' => $record]))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('taxa.scientific_name', 'like', "%{$search}%")
                        ->orWhere('taxa.common_name', 'like', "%{$search}%"))),
                TextColumn::make('family')->label('Familia')->placeholder('—'),
                TextColumn::make('occurrences')
                    ->label('Registros en GBIF')
                    ->numeric()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('region_species.occurrences', $direction)),
                TextColumn::make('missing')
                    ->label('Le falta')
                    ->state(fn (Taxa $record): array => array_values(array_filter([
                        ! $record->has_photo ? 'Foto' : null,
                        $record->has_photo && ! $record->has_gallery ? 'Galería' : null,
                        ! $record->has_text ? 'Texto ecológico' : null,
                    ])))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Galería' ? 'gray' : 'warning')
                    ->placeholder('Completa'),
            ])
            ->filters([
                SelectFilter::make('missing')
                    ->label('Le falta')
                    ->options([
                        'any' => 'Foto o texto',
                        'photo' => 'Foto',
                        'gallery' => 'Galería',
                        'text' => 'Texto ecológico',
                    ])
                    ->default('any')
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'any' => $query->whereRaw('NOT ('.self::HAS_PHOTO.' AND '.self::HAS_TEXT.')'),
                        'photo' => $query->whereRaw('NOT '.self::HAS_PHOTO),
                        'gallery' => $query->whereRaw('NOT '.self::HAS_GALLERY),
                        'text' => $query->whereRaw('NOT '.self::HAS_TEXT),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('prioritize')
                    ->label('Priorizar')
                    ->icon(Heroicon::OutlinedBolt)
                    ->action(function (Taxa $record): void {
                        self::prioritize($record);
                        Notification::make()->title('Se completará en los próximos minutos')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('prioritize')
                    ->label('Priorizar seleccionadas')
                    ->icon(Heroicon::OutlinedBolt)
                    ->action(function (Collection $records): void {
                        $records->each(fn (Taxa $record) => self::prioritize($record));
                        Notification::make()->title("{$records->count()} especies en cola")->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('region_species.occurrences', 'desc')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('Todo completo')
            ->emptyStateDescription('Las especies de este departamento ya tienen foto y texto ecológico, o aún no se han importado.');
    }

    /** Encola lo que le falta a la especie, por delante de los lotes. */
    private static function prioritize(Taxa $taxon): void
    {
        if (! $taxon->has_photo) {
            EnrichSpeciesJob::dispatch($taxon->scientific_name);
        } elseif (! $taxon->has_gallery) {
            FetchSpeciesGalleryJob::dispatch($taxon->id)->onQueue('interactive');
        }

        if (! $taxon->has_text) {
            GenerateEcologyTextJob::dispatch($taxon->id, EcologyTextService::POOL_BATCH)->onQueue('interactive');
        }
    }
}
