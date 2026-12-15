<?php

namespace App\Filament\Resources\Taxas\Actions;

use App\Models\Taxa;
use App\Services\Biodiversity\ManualPhotoService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Acciones para que el equipo suba una foto propia de la especie (con autor
 * y licencia) o la retire. La foto subida manda sobre las fuentes externas.
 */
class ManualPhotoActions
{
    public static function upload(): Action
    {
        return Action::make('uploadPhoto')
            ->label(fn (Taxa $record): string => self::hasManual($record) ? 'Cambiar foto' : 'Subir foto')
            ->icon(Heroicon::OutlinedCamera)
            ->color('primary')
            ->modalHeading(fn (Taxa $record): string => "Foto de {$record->scientific_name}")
            ->modalDescription('Se mostrará en la ficha y en el explorador en lugar de la foto de iNaturalist o la de su género o familia.')
            ->modalSubmitActionLabel('Guardar foto')
            ->fillForm(fn (Taxa $record): array => self::currentData($record))
            ->schema([
                FileUpload::make('path')
                    ->label('Foto')
                    ->image()
                    ->imageEditor()
                    ->imageEditorAspectRatioOptions(['4:3', '1:1', '16:9'])
                    ->disk('public')
                    ->directory('species/photos')
                    ->visibility('public')
                    ->maxSize(5120)
                    ->helperText('JPG, PNG o WebP de hasta 5 MB. Mejor si la especie se ve completa y nítida.')
                    ->required(),
                TextInput::make('author')
                    ->label('Autor de la foto')
                    ->placeholder('Juan Pérez')
                    ->required()
                    ->maxLength(150),
                Select::make('license')
                    ->label('Licencia')
                    ->options(ManualPhotoService::LICENSES)
                    ->default('CC-BY')
                    ->required()
                    ->native(false),
                TextInput::make('source_url')
                    ->label('Enlace a la fuente (opcional)')
                    ->url()
                    ->placeholder('https://...'),
            ])
            ->action(function (Taxa $record, array $data): void {
                app(ManualPhotoService::class)->save($record, $data['path'], $data['author'], $data['license'], $data['source_url'] ?? null);
                $record->unsetRelation('apiReferences');

                Notification::make()->title('Foto guardada')->body('Ya se muestra en la app.')->success()->send();
            });
    }

    public static function remove(): Action
    {
        return Action::make('removePhoto')
            ->label('Quitar foto subida')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Taxa $record): bool => self::hasManual($record))
            ->requiresConfirmation()
            ->modalDescription('La especie vuelve a mostrar la foto de iNaturalist o, si no tiene, la de su género o familia.')
            ->action(function (Taxa $record): void {
                app(ManualPhotoService::class)->remove($record);
                $record->unsetRelation('apiReferences');

                Notification::make()->title('Foto retirada')->success()->send();
            });
    }

    private static function hasManual(Taxa $record): bool
    {
        // En la tabla llega como columna calculada; en la vista se consulta.
        return isset($record->has_manual_photo)
            ? (bool) $record->has_manual_photo
            : app(ManualPhotoService::class)->photoFor($record) !== null;
    }

    private static function currentData(Taxa $record): array
    {
        $reference = $record->apiReferences()->where('api_source', ManualPhotoService::SOURCE)->first();

        return $reference ? [
            'path' => $reference->data['path'] ?? null,
            'author' => $reference->data['author'] ?? null,
            'license' => $reference->data['license_code'] ?? 'CC-BY',
            'source_url' => $reference->data['source_url'] ?? null,
        ] : ['license' => 'CC-BY'];
    }
}
