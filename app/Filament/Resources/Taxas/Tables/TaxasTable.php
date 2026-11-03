<?php

namespace App\Filament\Resources\Taxas\Tables;

use App\Enums\ConservationStatus;
use App\Filament\Resources\Taxas\Actions\ManualPhotoActions;
use App\Models\Taxa;
use App\Models\TaxonApiReference;
use App\Services\Biodiversity\GroupPhotoService;
use App\Services\Biodiversity\ManualPhotoService;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TaxasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo_url')
                    ->label('')
                    ->circular()
                    ->imageSize(40),
                TextColumn::make('scientific_name')
                    ->label('Especie')
                    ->description(fn (Taxa $record): ?string => $record->common_name)
                    ->extraAttributes(['class' => 'italic'])
                    ->searchable()
                    ->sortable(),
                TextColumn::make('photo_status')
                    ->label('Foto')
                    ->state(fn (Taxa $record): ?string => self::photoStatus($record))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'manual' => 'Subida por el equipo',
                        'genus' => 'Foto de su género',
                        'family' => 'Foto de su familia',
                        default => 'Sin foto',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        'manual' => Heroicon::OutlinedCheckBadge,
                        'genus', 'family' => Heroicon::OutlinedPhoto,
                        default => Heroicon::OutlinedNoSymbol,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'manual' => 'success',
                        'genus', 'family' => 'warning',
                        default => 'danger',
                    })
                    ->tooltip(fn (?string $state): ?string => match ($state) {
                        'genus', 'family' => 'La app muestra una foto de otra especie del grupo. Súbele una propia.',
                        'none' => 'La app no tiene ninguna foto para mostrar.',
                        default => null,
                    }),
                TextColumn::make('common_name')
                    ->label('Nombre común')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('family')
                    ->label('Familia')
                    ->description(fn (Taxa $record): ?string => $record->class)
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('conservation_status')
                    ->label('Conservación')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->value ?? $state)
                    ->tooltip(fn (Taxa $record) => ConservationStatus::tryFrom((string) $record->conservation_status)?->getLabel())
                    ->color(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getColor() ?? 'gray')
                    ->placeholder('—')
                    ->sortable(),
                IconColumn::make('is_native')
                    ->label('Nativa')
                    ->boolean()
                    ->alignCenter(),
                IconColumn::make('is_endemic')
                    ->label('Endémica')
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('observation_count')
                    ->label('Observaciones')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('kingdom')->label('Reino')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('order_name')->label('Orden')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('genus')->label('Género')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('iucn_category')->label('UICN')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sync_status')
                    ->label('Sincronización')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'synced' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_observed_at')
                    ->label('Última observación')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // Foto y origen de la foto con subconsultas (sin cargar el JSON completo):
            // la subida por el equipo va primero, luego la de iNaturalist.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->addSelect([
                    'photo_url' => TaxonApiReference::query()
                        ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.default_photo.square_url'))")
                        ->whereColumn('taxon_id', 'taxa.id')
                        ->whereIn('api_source', [ManualPhotoService::SOURCE, 'inaturalist'])
                        ->whereRaw("JSON_TYPE(JSON_EXTRACT(data, '$.default_photo')) = 'OBJECT'")
                        ->orderByRaw("api_source = 'manual' DESC")
                        ->limit(1),
                ])
                ->selectRaw(self::HAS_MANUAL_PHOTO.' AS has_manual_photo')
                ->selectRaw(self::HAS_OWN_PHOTO.' AS has_own_photo'))
            ->filters([
                SelectFilter::make('photo')
                    ->label('Foto')
                    ->options([
                        'none' => 'Sin foto propia (usa la del género o familia, o ninguna)',
                        'manual' => 'Subida por el equipo',
                        'external' => 'De iNaturalist u otra fuente',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'none' => $query->whereRaw('NOT '.self::HAS_MANUAL_PHOTO)->whereRaw('NOT '.self::HAS_OWN_PHOTO),
                        'manual' => $query->whereRaw(self::HAS_MANUAL_PHOTO),
                        'external' => $query->whereRaw('NOT '.self::HAS_MANUAL_PHOTO)->whereRaw(self::HAS_OWN_PHOTO),
                        default => $query,
                    }),
                SelectFilter::make('conservation_status')
                    ->label('Estado de conservación')
                    ->options(ConservationStatus::class)
                    ->multiple(),
                SelectFilter::make('kingdom')
                    ->label('Reino')
                    ->options(fn (): array => Taxa::query()->whereNotNull('kingdom')->where('kingdom', '!=', '')->distinct()->orderBy('kingdom')->pluck('kingdom', 'kingdom')->all()),
                SelectFilter::make('class')
                    ->label('Clase')
                    ->options(fn (): array => Taxa::query()->whereNotNull('class')->where('class', '!=', '')->distinct()->orderBy('class')->pluck('class', 'class')->all())
                    ->searchable(),
                TernaryFilter::make('is_native')->label('Nativa'),
                TernaryFilter::make('is_endemic')->label('Endémica'),
                TernaryFilter::make('is_introduced')->label('Introducida'),
                SelectFilter::make('sync_status')
                    ->label('Sincronización')
                    ->options(['pending' => 'Pendiente', 'syncing' => 'Sincronizando', 'synced' => 'Sincronizada', 'failed' => 'Falló']),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                ManualPhotoActions::upload()->iconButton()->tooltip(fn (Taxa $record): string => $record->has_manual_photo ? 'Cambiar foto' : 'Subir foto'),
                ViewAction::make(),
                ActionGroup::make([
                    EditAction::make(),
                    ManualPhotoActions::remove(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('observation_count', 'desc')
            ->paginated([25, 50, 100]);
    }

    private const HAS_MANUAL_PHOTO = "EXISTS (SELECT 1 FROM taxon_api_references p WHERE p.taxon_id = taxa.id AND p.api_source = 'manual')";

    // Foto propia de una fuente externa: iNaturalist o EOL, o medios de GBIF.
    private const HAS_OWN_PHOTO = "EXISTS (SELECT 1 FROM taxon_api_references p WHERE p.taxon_id = taxa.id AND (
        (p.api_source IN ('inaturalist', 'eol') AND JSON_TYPE(JSON_EXTRACT(p.data, '$.default_photo')) = 'OBJECT')
        OR (p.api_source = 'gbif' AND JSON_LENGTH(JSON_EXTRACT(p.data, '$.media')) > 0)))";

    /** manual, external, genus, family o none (sin ninguna foto que mostrar). */
    private static function photoStatus(Taxa $record): ?string
    {
        if ($record->has_manual_photo) {
            return 'manual';
        }

        if ($record->has_own_photo) {
            return null; // Foto de iNaturalist u otra fuente: sin badge para no recargar la tabla.
        }

        return app(GroupPhotoService::class)->fallbackRank($record->genus, $record->family) ?? 'none';
    }
}
