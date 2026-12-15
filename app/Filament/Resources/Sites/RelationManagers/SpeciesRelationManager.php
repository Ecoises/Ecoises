<?php

namespace App\Filament\Resources\Sites\RelationManagers;

use App\Filament\Imports\SiteSpeciesImporter;
use App\Models\SiteSpecies;
use App\Models\Taxa;
use App\Services\Biodiversity\SiteChecklistService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Lista de especies de la sede: importación desde CSV (plantilla Darwin Core)
 * y revisión de los nombres que GBIF no reconoció con seguridad.
 */
class SpeciesRelationManager extends RelationManager
{
    protected static string $relationship = 'species';

    protected static ?string $title = 'Especies de la sede';

    protected static ?string $modelLabel = 'especie';

    protected static ?string $pluralModelLabel = 'especies';

    private const REVIEW = [
        SiteSpecies::REVIEW_APPROVED => 'Aprobada',
        SiteSpecies::REVIEW_PENDING => 'Por revisar',
        SiteSpecies::REVIEW_REJECTED => 'Descartada',
    ];

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('verbatim_scientific_name')->label('Nombre en la lista')->required()->maxLength(255),
            Select::make('taxon_id')
                ->label('Especie del catálogo')
                ->helperText('Busca el nombre aceptado. Si no aparece, se puede crear desde Especies.')
                ->relationship('taxon', 'scientific_name')
                ->searchable()
                ->getOptionLabelFromRecordUsing(fn (Taxa $record): string => trim($record->scientific_name.' '.($record->common_name ? "({$record->common_name})" : ''))),
            TextInput::make('research_group')->label('Semillero o grupo')->maxLength(80),
            TextInput::make('recorded_by')->label('Registrado por')->maxLength(255),
            TextInput::make('event_date')->label('Fecha (AAAA, AAAA-MM o AAAA-MM-DD)')->maxLength(30),
            TextInput::make('individual_count')->label('Número de registros')->numeric()->minValue(0),
            Select::make('review_status')->label('Estado')->options(self::REVIEW)->required()->native(false),
            Textarea::make('reference')->label('Referencia o cita')->rows(2)->columnSpanFull(),
            Textarea::make('remarks')->label('Observaciones')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('verbatim_scientific_name')
            ->modifyQueryUsing(fn ($query) => $query->with('taxon:id,scientific_name,common_name'))
            ->columns([
                TextColumn::make('verbatim_scientific_name')
                    ->label('Nombre en la lista')
                    ->description(fn (SiteSpecies $record): ?string => $record->taxon && $record->taxon->scientific_name !== $record->verbatim_scientific_name
                        ? '→ '.$record->taxon->scientific_name
                        : $record->taxon?->common_name)
                    ->extraAttributes(['class' => 'italic'])
                    ->searchable()
                    ->sortable(),
                TextColumn::make('research_group')->label('Grupo')->badge()->color('gray')->placeholder('—')->sortable(),
                TextColumn::make('recorded_by')->label('Registrado por')->placeholder('—')->toggleable(),
                TextColumn::make('individual_count')->label('Registros')->numeric()->alignEnd()->placeholder('—'),
                TextColumn::make('match_type')
                    ->label('GBIF')
                    ->badge()
                    ->formatStateUsing(fn (?string $state, SiteSpecies $record): string => trim(($state ?? '—').' '.($record->match_confidence ? "{$record->match_confidence}%" : '')))
                    ->color(fn (?string $state): string => match ($state) {
                        'EXACT' => 'success',
                        'FUZZY' => 'warning',
                        default => 'danger',
                    })
                    ->toggleable(),
                TextColumn::make('review_status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::REVIEW[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        SiteSpecies::REVIEW_APPROVED => 'success',
                        SiteSpecies::REVIEW_PENDING => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('review_status')->label('Estado')->options(self::REVIEW),
                SelectFilter::make('research_group')
                    ->label('Grupo')
                    ->options(fn (): array => $this->getOwnerRecord()->species()->whereNotNull('research_group')
                        ->distinct()->orderBy('research_group')->pluck('research_group', 'research_group')->all()),
            ])
            ->headerActions([
                ImportAction::make()
                    ->label('Importar lista (CSV)')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->importer(SiteSpeciesImporter::class)
                    ->options(fn (): array => ['site_id' => $this->getOwnerRecord()->getKey()])
                    ->modalDescription('Sube la lista del semillero en CSV (en Excel: Guardar como → CSV UTF-8). Descarga el ejemplo para ver las columnas. Los nombres se buscan en GBIF; los que no reconozca con seguridad quedan "Por revisar".'),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label('Buscar en GBIF')
                    ->icon(Heroicon::OutlinedMagnifyingGlass)
                    ->visible(fn (SiteSpecies $record): bool => $record->review_status === SiteSpecies::REVIEW_PENDING)
                    ->action(function (SiteSpecies $record, SiteChecklistService $service): void {
                        $match = $service->match($record->verbatim_scientific_name);
                        $record->update([
                            'taxon_id' => $match['taxon']?->id,
                            'gbif_taxon_key' => $match['gbif_taxon_key'],
                            'match_type' => $match['match_type'],
                            'match_confidence' => $match['match_confidence'],
                            'review_status' => $match['review_status'],
                        ]);
                        Notification::make()
                            ->title($match['taxon'] ? "Enlazada con {$match['taxon']->scientific_name}" : 'GBIF sigue sin reconocerla: enlázala a mano')
                            ->{$match['taxon'] ? 'success' : 'warning'}()
                            ->send();
                    }),
                EditAction::make()->label('Revisar'),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('verbatim_scientific_name');
    }
}
