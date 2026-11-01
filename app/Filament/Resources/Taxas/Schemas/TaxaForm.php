<?php

namespace App\Filament\Resources\Taxas\Schemas;

use App\Enums\ConservationStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class TaxaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Especie')
                    ->persistTabInQueryString()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Identificación')
                            ->icon(Heroicon::OutlinedIdentification)
                            ->schema([
                                TextInput::make('scientific_name')
                                    ->label('Nombre científico')
                                    ->helperText('Sin autor: el autor va en su propio campo.')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('common_name')
                                    ->label('Nombre común')
                                    ->maxLength(255),
                                TextInput::make('taxon_author')
                                    ->label('Autor del taxón')
                                    ->placeholder('Linnaeus, 1758'),
                                TextInput::make('inventory_author')
                                    ->label('Autor del inventario'),
                                Textarea::make('attribution')
                                    ->label('Atribución')
                                    ->rows(2)
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make('Taxonomía')
                            ->icon(Heroicon::OutlinedRectangleGroup)
                            ->schema([
                                TextInput::make('kingdom')->label('Reino'),
                                TextInput::make('phylum')->label('Filo'),
                                TextInput::make('class')->label('Clase'),
                                TextInput::make('order_name')->label('Orden'),
                                TextInput::make('family')->label('Familia'),
                                TextInput::make('genus')->label('Género'),
                                TextInput::make('species')->label('Epíteto específico'),
                            ])
                            ->columns(3),

                        Tab::make('Conservación')
                            ->icon(Heroicon::OutlinedShieldExclamation)
                            ->schema([
                                Select::make('conservation_status')
                                    ->label('Estado de conservación')
                                    ->options(ConservationStatus::class)
                                    ->native(false),
                                Select::make('conservation_status_scope')
                                    ->label('Alcance')
                                    ->options(['colombia' => 'Colombia', 'global' => 'Global'])
                                    ->native(false),
                                TextInput::make('conservation_status_source')->label('Fuente'),
                                TextInput::make('conservation_status_authority')->label('Autoridad'),
                                TextInput::make('conservation_status_url')
                                    ->label('Enlace a la fuente')
                                    ->url()
                                    ->columnSpanFull(),
                                Fieldset::make('Lista Roja de la UICN')
                                    ->schema([
                                        Select::make('iucn_category')
                                            ->label('Categoría UICN')
                                            ->options(ConservationStatus::class)
                                            ->native(false),
                                        TextInput::make('iucn_taxon_id')->label('ID en la UICN'),
                                    ])
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make('Distribución')
                            ->icon(Heroicon::OutlinedMapPin)
                            ->schema([
                                Toggle::make('is_native')->label('Nativa de Colombia'),
                                Toggle::make('is_endemic')->label('Endémica'),
                                Toggle::make('is_introduced')->label('Introducida'),
                            ])
                            ->columns(3),

                        Tab::make('Sincronización')
                            ->icon(Heroicon::OutlinedArrowPath)
                            ->schema([
                                Select::make('sync_status')
                                    ->label('Estado')
                                    ->options(['pending' => 'Pendiente', 'syncing' => 'Sincronizando', 'synced' => 'Sincronizada', 'failed' => 'Falló'])
                                    ->disabled()
                                    ->dehydrated(false),
                                DateTimePicker::make('last_synced_at')->label('Última sincronización')->disabled()->dehydrated(false),
                                TextInput::make('gbif_taxon_key')->label('Clave GBIF')->disabled()->dehydrated(false),
                                TextInput::make('inat_taxon_id')->label('ID iNaturalist')->disabled()->dehydrated(false),
                                TextInput::make('observation_count')->label('Observaciones')->numeric()->disabled()->dehydrated(false),
                                TextInput::make('local_records_count')->label('Registros locales')->numeric()->disabled()->dehydrated(false),
                            ])
                            ->columns(2)
                            ->visibleOn('edit'),
                    ]),
            ]);
    }
}
