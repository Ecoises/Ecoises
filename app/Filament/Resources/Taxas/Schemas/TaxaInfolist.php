<?php

namespace App\Filament\Resources\Taxas\Schemas;

use App\Enums\ConservationStatus;
use App\Models\Taxa;
use App\Services\Biodiversity\ManualPhotoService;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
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
                            TextEntry::make('scientific_name_authorship')
                                ->label('Autor del nombre')
                                ->placeholder('—'),
                            TextEntry::make('taxon_rank')
                                ->label('Rango')
                                ->badge()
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

                    Section::make('Registros en sedes')
                        ->icon(Heroicon::OutlinedClipboardDocumentList)
                        ->schema([
                            RepeatableEntry::make('siteRecords')
                                ->hiddenLabel()
                                ->schema([
                                    TextEntry::make('site.name')->label('Sede'),
                                    TextEntry::make('research_group')->label('Grupo')->placeholder('—'),
                                    TextEntry::make('recorded_by')->label('Registrado por')->placeholder('—'),
                                    TextEntry::make('individual_count')->label('Registros')->placeholder('—'),
                                    TextEntry::make('reference')->label('Referencia')->placeholder('—')->columnSpanFull(),
                                ])
                                ->columns(2)
                                ->placeholder('No aparece en ninguna lista de sede.'),
                        ])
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
                            TextEntry::make('iucn_category')
                                ->label('Lista Roja UICN')
                                ->badge()
                                ->formatStateUsing(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getLabel() ?? $state)
                                ->color(fn (?string $state) => ConservationStatus::tryFrom((string) $state)?->getColor() ?? 'gray')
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
                            TextEntry::make('inat_observations_count')->label('Observaciones en iNaturalist')->numeric(),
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
