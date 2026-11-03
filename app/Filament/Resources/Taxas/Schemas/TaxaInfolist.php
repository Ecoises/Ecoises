<?php

namespace App\Filament\Resources\Taxas\Schemas;

use App\Enums\ConservationStatus;
use App\Models\Taxa;
use App\Services\Biodiversity\ManualPhotoService;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class TaxaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    Section::make()
                        ->schema([
                            TextEntry::make('scientific_name')
                                ->hiddenLabel()
                                ->size('lg')
                                ->weight('bold')
                                ->fontFamily('serif')
                                ->extraAttributes(['class' => 'italic']),
                            TextEntry::make('common_name')
                                ->hiddenLabel()
                                ->placeholder('Sin nombre común'),
                            TextEntry::make('taxon_author')
                                ->label('Autor')
                                ->placeholder('—'),
                        ]),

                    Section::make('Taxonomía')
                        ->icon(Heroicon::OutlinedRectangleGroup)
                        ->schema([
                            TextEntry::make('kingdom')->label('Reino')->placeholder('—'),
                            TextEntry::make('phylum')->label('Filo')->placeholder('—'),
                            TextEntry::make('class')->label('Clase')->placeholder('—'),
                            TextEntry::make('order_name')->label('Orden')->placeholder('—'),
                            TextEntry::make('family')->label('Familia')->placeholder('—'),
                            TextEntry::make('genus')->label('Género')->placeholder('—'),
                        ])
                        ->columns(3),

                    Section::make('Importancia ecológica')
                        ->icon(Heroicon::OutlinedSparkles)
                        ->schema([
                            TextEntry::make('ecologyText.text')
                                ->hiddenLabel()
                                ->placeholder('Aún no tiene texto ecológico.'),
                        ])
                        ->collapsible(),

                    Section::make('Inventario')
                        ->icon(Heroicon::OutlinedClipboardDocumentList)
                        ->schema([
                            TextEntry::make('inventory_author')->label('Autor del inventario')->placeholder('—'),
                            TextEntry::make('attribution')->label('Atribución')->placeholder('—')->columnSpanFull(),
                        ])
                        ->columns(2)
                        ->collapsible()
                        ->collapsed(),
                ])
                    ->columnSpan(['lg' => 2]),

                Group::make([
                    Section::make()
                        ->schema([
                            ImageEntry::make('photo')
                                ->hiddenLabel()
                                ->state(fn (Taxa $record): ?string => self::photo($record)['medium_url'] ?? null)
                                ->imageWidth('100%')
                                ->imageHeight('auto')
                                ->extraImgAttributes(['class' => 'rounded-lg object-cover aspect-[4/3]'])
                                ->placeholder('Sin foto'),
                            TextEntry::make('photo_attribution')
                                ->hiddenLabel()
                                ->state(fn (Taxa $record): ?string => self::photo($record)['attribution'] ?? null)
                                ->badge(fn (Taxa $record): bool => (bool) (self::photo($record)['manual'] ?? false))
                                ->color('success')
                                ->size('xs')
                                ->visible(fn (Taxa $record): bool => filled(self::photo($record)['attribution'] ?? null)),
                        ]),

                    Section::make('Conservación')
                        ->icon(Heroicon::OutlinedShieldExclamation)
                        ->schema([
                            TextEntry::make('conservation_status')
                                ->label('Estado')
                                ->badge()
                                ->formatStateUsing(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getLabel() ?? $state)
                                ->color(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getColor() ?? 'gray')
                                ->placeholder('Sin evaluar'),
                            TextEntry::make('iucn_category')
                                ->label('Lista Roja UICN')
                                ->badge()
                                ->formatStateUsing(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getLabel() ?? $state)
                                ->color(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getColor() ?? 'gray')
                                ->placeholder('—'),
                            TextEntry::make('conservation_status_source')
                                ->label('Fuente')
                                ->url(fn (Taxa $record): ?string => $record->conservation_status_url, shouldOpenInNewTab: true)
                                ->placeholder('—'),
                        ]),

                    Section::make('Distribución')
                        ->icon(Heroicon::OutlinedMapPin)
                        ->schema([
                            IconEntry::make('is_native')->label('Nativa')->boolean(),
                            IconEntry::make('is_endemic')->label('Endémica')->boolean(),
                            IconEntry::make('is_introduced')->label('Introducida')->boolean(),
                        ])
                        ->columns(3),

                    Section::make('Actividad')
                        ->icon(Heroicon::OutlinedChartBar)
                        ->schema([
                            TextEntry::make('observation_count')->label('Observaciones')->numeric(),
                            TextEntry::make('local_records_count')->label('Registros locales')->numeric(),
                            TextEntry::make('last_observed_at')->label('Última observación')->since()->placeholder('—'),
                            TextEntry::make('last_synced_at')->label('Sincronizada')->since()->placeholder('Nunca'),
                        ])
                        ->columns(2),
                ])
                    ->columnSpan(['lg' => 1]),
            ]);
    }

    /** Foto que ve la app: la subida por el equipo o, si no hay, la de iNaturalist. */
    private static function photo(Taxa $record): array
    {
        return app(ManualPhotoService::class)->photoFor($record)
            ?? $record->apiReferences->firstWhere('api_source', 'inaturalist')?->data['default_photo']
            ?? [];
    }
}
