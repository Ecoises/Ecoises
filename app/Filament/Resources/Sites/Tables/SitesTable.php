<?php

namespace App\Filament\Resources\Sites\Tables;

use App\Models\Site;
use App\Models\SiteSpecies;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SitesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'species',
                'species as pending_count' => fn (Builder $query) => $query->where('review_status', SiteSpecies::REVIEW_PENDING),
            ]))
            ->columns([
                TextColumn::make('name')
                    ->label('Sede')
                    ->description(fn (Site $record): ?string => $record->institution)
                    ->searchable(),
                TextColumn::make('species_count')->label('Especies en la lista')->numeric()->alignEnd(),
                TextColumn::make('pending_count')
                    ->label('Por revisar')
                    ->numeric()
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->alignEnd(),
                TextColumn::make('radius_km')->label('Radio (km)')->alignEnd(),
                IconColumn::make('is_active')->label('Activa')->boolean()->alignCenter(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
