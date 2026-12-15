<?php

namespace App\Filament\Imports;

use App\Models\SiteSpecies;
use App\Services\Biodiversity\SiteChecklistService;
use App\Services\Biodiversity\SpeciesMerger;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;

/**
 * Importa la lista de especies de una sede desde un CSV con columnas de
 * Darwin Core (la plantilla se descarga desde el mismo botón de importar).
 *
 * Cada nombre se empareja con GBIF (SiteChecklistService): los seguros quedan
 * aprobados y enlazados; los dudosos, pendientes de revisión en el panel.
 * Volver a subir la misma lista actualiza las filas en vez de duplicarlas.
 */
class SiteSpeciesImporter extends Importer
{
    protected static ?string $model = SiteSpecies::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('verbatim_scientific_name')
                ->label('Nombre científico')
                ->exampleHeader('scientificName')
                ->guess(['scientificName', 'scientific_name', 'nombre cientifico', 'nombre científico', 'especie', 'species'])
                ->requiredMapping()
                ->rules(['required', 'max:255'])
                ->example('Quiscalus lugubris'),
            ImportColumn::make('vernacular_name')
                ->label('Nombre común')
                ->exampleHeader('vernacularName')
                ->guess(['vernacularName', 'nombre comun', 'nombre común'])
                ->rules(['nullable', 'max:255'])
                ->example('Chamón'),
            ImportColumn::make('kingdom')
                ->label('Reino (ayuda a GBIF)')
                ->exampleHeader('kingdom')
                ->guess(['kingdom', 'reino'])
                ->fillRecordUsing(fn () => null)
                ->example('Animalia'),
            ImportColumn::make('class')
                ->label('Clase (ayuda a GBIF)')
                ->exampleHeader('class')
                ->guess(['class', 'clase'])
                ->fillRecordUsing(fn () => null)
                ->example('Aves'),
            ImportColumn::make('family')
                ->label('Familia (ayuda a GBIF)')
                ->exampleHeader('family')
                ->guess(['family', 'familia'])
                ->fillRecordUsing(fn () => null)
                ->example('Icteridae'),
            ImportColumn::make('research_group')
                ->label('Semillero o grupo')
                ->exampleHeader('group')
                ->guess(['group', 'grupo', 'semillero', 'researchGroup'])
                ->rules(['nullable', 'max:80'])
                ->example('Ornitología'),
            ImportColumn::make('recorded_by')
                ->label('Registrado por')
                ->exampleHeader('recordedBy')
                ->guess(['recordedBy', 'registrado por', 'observador', 'autor'])
                ->rules(['nullable', 'max:255'])
                ->example('Nombre Apellido'),
            ImportColumn::make('event_date')
                ->label('Fecha del registro')
                ->exampleHeader('eventDate')
                ->guess(['eventDate', 'fecha', 'year', 'año'])
                ->rules(['nullable', 'regex:/^\d{4}(-\d{2}(-\d{2})?)?(\/\d{4}(-\d{2}(-\d{2})?)?)?$/'])
                ->example('2025-03-14'),
            ImportColumn::make('individual_count')
                ->label('Número de registros')
                ->exampleHeader('individualCount')
                ->guess(['individualCount', 'registros', 'individuos', 'abundancia'])
                ->integer()
                ->rules(['nullable', 'integer', 'min:0'])
                ->example('12'),
            ImportColumn::make('basis_of_record')
                ->label('Tipo de registro')
                ->exampleHeader('basisOfRecord')
                ->guess(['basisOfRecord', 'tipo de registro'])
                ->rules(['nullable', 'in:HumanObservation,MachineObservation,PreservedSpecimen,LivingSpecimen,MaterialSample,Occurrence'])
                ->example('HumanObservation'),
            ImportColumn::make('latitude')
                ->label('Latitud')
                ->exampleHeader('decimalLatitude')
                ->guess(['decimalLatitude', 'latitud', 'lat'])
                ->numeric()
                ->rules(['nullable', 'numeric', 'between:-90,90'])
                ->example('10.3897'),
            ImportColumn::make('longitude')
                ->label('Longitud')
                ->exampleHeader('decimalLongitude')
                ->guess(['decimalLongitude', 'longitud', 'lng', 'lon'])
                ->numeric()
                ->rules(['nullable', 'numeric', 'between:-180,180'])
                ->example('-73.1985'),
            ImportColumn::make('locality')
                ->label('Localidad')
                ->exampleHeader('locality')
                ->guess(['locality', 'localidad', 'lugar'])
                ->rules(['nullable', 'max:255'])
                ->example('Jardín de la sede'),
            ImportColumn::make('reference')
                ->label('Referencia o cita')
                ->exampleHeader('associatedReferences')
                ->guess(['associatedReferences', 'referencia', 'cita', 'doi'])
                ->rules(['nullable', 'max:2000']),
            ImportColumn::make('remarks')
                ->label('Observaciones')
                ->exampleHeader('occurrenceRemarks')
                ->guess(['occurrenceRemarks', 'observaciones', 'notas'])
                ->rules(['nullable', 'max:2000'])
                ->example('Común en zonas abiertas'),
        ];
    }

    /** Mensajes en español para el CSV de filas con errores que reciben los semilleros. */
    public function getValidationMessages(): array
    {
        return [
            'verbatim_scientific_name.required' => 'Falta el nombre científico.',
            'event_date.regex' => 'La fecha debe ser AAAA, AAAA-MM o AAAA-MM-DD (ej. 2025-03-14).',
            'individual_count.*' => 'El número de registros debe ser un entero positivo.',
            'basis_of_record.in' => 'Tipo de registro no válido: HumanObservation, MachineObservation, PreservedSpecimen, LivingSpecimen, MaterialSample u Occurrence.',
            'latitude.*' => 'La latitud debe ser un número entre -90 y 90.',
            'longitude.*' => 'La longitud debe ser un número entre -180 y 180.',
            '*.max' => 'El texto es demasiado largo.',
            ...parent::getValidationMessages(),
        ];
    }

    public function resolveRecord(): SiteSpecies
    {
        return SiteSpecies::firstOrNew([
            'site_id' => $this->options['site_id'],
            'verbatim_scientific_name' => SpeciesMerger::stripAuthorship(trim((string) $this->data['verbatim_scientific_name'])),
            'research_group' => filled($this->data['research_group'] ?? null) ? trim($this->data['research_group']) : null,
        ]);
    }

    protected function beforeSave(): void
    {
        /** @var SiteSpecies $record */
        $record = $this->record;
        $record->imported_by ??= $this->import->user_id;

        // Una fila ya revisada a mano no se vuelve a emparejar.
        if ($record->exists && $record->review_status === SiteSpecies::REVIEW_APPROVED && $record->taxon_id) {
            return;
        }

        $match = app(SiteChecklistService::class)->match($record->verbatim_scientific_name, [
            'kingdom' => $this->data['kingdom'] ?? null,
            'class' => $this->data['class'] ?? null,
            'family' => $this->data['family'] ?? null,
        ]);

        $record->fill([
            'taxon_id' => $match['taxon']?->id,
            'gbif_taxon_key' => $match['gbif_taxon_key'],
            'match_type' => $match['match_type'],
            'match_confidence' => $match['match_confidence'],
            'review_status' => $match['review_status'],
        ]);
    }

    public static function getCompletedNotificationTitle(Import $import): string
    {
        return 'Lista de la sede importada';
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $pending = SiteSpecies::where('site_id', $import->getOptions()['site_id'] ?? null)
            ->where('review_status', SiteSpecies::REVIEW_PENDING)->count();

        $body = Number::format($import->successful_rows).' '.str('especie')->plural($import->successful_rows).' importadas.';
        if ($pending > 0) {
            $body .= ' '.Number::format($pending).' quedan pendientes de revisión (GBIF no las reconoció con seguridad).';
        }
        if ($failed = $import->getFailedRowsCount()) {
            $body .= ' '.Number::format($failed).' '.str('fila')->plural($failed).' con errores: descarga el CSV para corregirlas.';
        }

        return $body;
    }
}
