<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Coverage\CoverageStats;
use App\Filament\Widgets\Coverage\MissingSpeciesTable;
use App\Models\RegionSpecies;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Cuánta información ecológica tienen las especies de cada departamento de
 * evaluación (las nueve sedes de la Universidad Nacional).
 */
class EcologyCoverage extends BaseDashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'cobertura-ecologica';

    protected static ?string $title = 'Cobertura ecológica';

    protected static ?string $navigationLabel = 'Cobertura ecológica';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = 'Biodiversidad';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'editor']) ?? false;
    }

    public function getSubheading(): ?string
    {
        return 'Qué tan completa está la información de las especies de cada departamento de evaluación.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Select::make('region')
                        ->label('Departamento')
                        ->options(collect(config('regions.departments'))
                            ->mapWithKeys(fn (array $department, string $code) => [$code => "{$department['name']} · {$department['campus']}"])
                            ->all())
                        ->default(config('regions.priority')[0] ?? 'COL.12_2')
                        ->selectablePlaceholder(false)
                        ->native(false),
                ])
                ->columns(['md' => 2]),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            CoverageStats::class,
            MissingSpeciesTable::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    /** Código del departamento elegido (o el piloto). */
    public static function selectedRegion(?array $filters): string
    {
        $code = $filters['region'] ?? null;

        return array_key_exists((string) $code, config('regions.departments'))
            ? $code
            : (config('regions.priority')[0] ?? 'COL.12_2');
    }

    public static function regionLabel(?array $filters): string
    {
        return RegionSpecies::regionName(self::selectedRegion($filters));
    }
}
