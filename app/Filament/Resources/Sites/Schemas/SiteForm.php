<?php

namespace App\Filament\Resources\Sites\Schemas;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class SiteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Sede')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => blank($get('slug')) ? $set('slug', Str::slug((string) $state)) : null),
                        TextInput::make('slug')
                            ->label('Identificador')
                            ->helperText('Se usa en la configuración del piloto (PILOT_SITE).')
                            ->required()
                            ->alphaDash()
                            ->maxLength(60)
                            ->unique(ignoreRecord: true),
                        TextInput::make('short_name')
                            ->label('Nombre corto')
                            ->helperText('Etiqueta de las tarjetas del explorador, p. ej. "UNAL de La Paz".')
                            ->maxLength(40),
                        TextInput::make('institution')->label('Institución')->maxLength(255),
                        Select::make('region_code')
                            ->label('Departamento')
                            ->options(fn (): array => collect(config('regions.departments', []))
                                ->mapWithKeys(fn (array $region, string $code) => [$code => $region['name']])->all())
                            ->searchable(),
                        Toggle::make('is_active')->label('Activa')->default(true),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Ubicación')
                    ->description('Centro de la sede y radio para mostrar las especies cercanas. El polígono del predio es opcional: GeoJSON exportado de geojson.io o convertido desde el KML de Google Earth.')
                    ->schema([
                        TextInput::make('latitude')->label('Latitud')->numeric()->required()->minValue(-90)->maxValue(90),
                        TextInput::make('longitude')->label('Longitud')->numeric()->required()->minValue(-180)->maxValue(180),
                        TextInput::make('radius_km')->label('Radio de especies cercanas (km)')->numeric()->required()->default(5)->minValue(0.1)->maxValue(200),
                        TextInput::make('area_ha')->label('Área del predio (ha)')->numeric(),
                        Textarea::make('boundary')
                            ->label('Polígono del predio (GeoJSON)')
                            ->rows(4)
                            ->columnSpanFull()
                            ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_SLASHES) : $state)
                            ->dehydrateStateUsing(fn (?string $state) => self::polygon($state))
                            ->rule(fn () => function (string $attribute, $value, Closure $fail): void {
                                if (filled($value) && self::polygon($value) === null) {
                                    $fail('Debe ser un Polygon en GeoJSON (o un Feature / FeatureCollection que lo contenga).');
                                }
                            }),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    /** Acepta Polygon, Feature o FeatureCollection y guarda solo el Polygon. */
    public static function polygon(?string $json): ?array
    {
        $data = json_decode((string) $json, true);
        if (! is_array($data)) {
            return null;
        }

        $data = match ($data['type'] ?? null) {
            'FeatureCollection' => $data['features'][0]['geometry'] ?? null,
            'Feature' => $data['geometry'] ?? null,
            default => $data,
        };

        return ($data['type'] ?? null) === 'Polygon' && count($data['coordinates'][0] ?? []) >= 4
            ? ['type' => 'Polygon', 'coordinates' => $data['coordinates']]
            : null;
    }
}
