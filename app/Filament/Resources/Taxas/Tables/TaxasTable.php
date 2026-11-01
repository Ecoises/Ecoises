<?php

namespace App\Filament\Resources\Taxas\Tables;

use App\Enums\ConservationStatus;
use App\Models\Taxa;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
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
            // Foto principal de iNaturalist en una sola subconsulta (sin cargar el JSON completo).
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect([
                'photo_url' => \App\Models\TaxonApiReference::query()
                    ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.default_photo.square_url'))")
                    ->whereColumn('taxon_id', 'taxa.id')
                    ->where('api_source', 'inaturalist')
                    ->limit(1),
            ]))
            ->filters([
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
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('observation_count', 'desc')
            ->paginated([25, 50, 100]);
    }
}
