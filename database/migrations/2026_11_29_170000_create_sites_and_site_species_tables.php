<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sitios de estudio (sedes, reservas, parques) y la lista de especies
 * registradas en cada uno por semilleros o inventarios publicados.
 *
 * Las columnas de la lista siguen Darwin Core (scientificName, recordedBy,
 * eventDate, basisOfRecord, associatedReferences…) para que un día la lista
 * se pueda publicar en SiB Colombia / GBIF sin transformarla.
 *
 * También mueve aquí el inventario de mamíferos de la sede La Paz que estaba
 * guardado en columnas sueltas de `taxa` (inventory_author, local_records_count,
 * attribution); esas columnas se borran en la migración siguiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name');
            $table->string('institution')->nullable();
            $table->string('region_code', 20)->nullable()->comment('Código GADM del departamento (config/regions.php)');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('radius_km', 6, 2)->default(5)->comment('Radio para "especies cercanas"');
            $table->json('boundary')->nullable()->comment('Polígono del predio en GeoJSON (Polygon)');
            $table->decimal('area_ha', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('site_species', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('taxon_id')->nullable()->constrained('taxa')->nullOnDelete();
            $table->unsignedInteger('gbif_taxon_key')->nullable()->index();
            $table->string('verbatim_scientific_name')->comment('Nombre tal como venía en la lista');
            $table->string('vernacular_name')->nullable();
            $table->string('research_group', 80)->nullable()->comment('Semillero o grupo: Ornitología, Herpetología…');
            $table->string('recorded_by')->nullable();
            $table->string('event_date', 30)->nullable()->comment('ISO 8601, admite año o año-mes');
            $table->unsignedInteger('individual_count')->nullable();
            $table->string('basis_of_record', 30)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('locality')->nullable();
            $table->text('reference')->nullable()->comment('associatedReferences: cita o DOI');
            $table->text('remarks')->nullable();
            $table->string('match_type', 20)->nullable()->comment('Resultado de GBIF species/match');
            $table->unsignedTinyInteger('match_confidence')->nullable();
            $table->string('review_status', 20)->default('approved')->index();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['site_id', 'taxon_id']);
            $table->unique(['site_id', 'verbatim_scientific_name', 'research_group'], 'site_species_site_name_group_unique');
        });

        $siteId = DB::table('sites')->insertGetId([
            'slug' => 'unal-la-paz',
            'name' => 'Universidad Nacional de Colombia, sede La Paz',
            'institution' => 'Universidad Nacional de Colombia',
            'region_code' => 'COL.12_2',
            'latitude' => 10.3897722,
            'longitude' => -73.1985111,
            'radius_km' => 5,
            'area_ha' => 50.80,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (! Schema::hasColumn('taxa', 'inventory_author')) {
            return;
        }

        DB::table('taxa')
            ->whereNotNull('inventory_author')
            ->orWhereNotNull('attribution')
            ->orWhere('local_records_count', '>', 0)
            ->orderBy('id')
            ->get()
            ->each(fn ($taxon) => DB::table('site_species')->insert([
                'site_id' => $siteId,
                'taxon_id' => $taxon->id,
                'gbif_taxon_key' => is_numeric($taxon->gbif_taxon_key ?? null) ? (int) $taxon->gbif_taxon_key : null,
                'verbatim_scientific_name' => $taxon->scientific_name,
                'vernacular_name' => $taxon->common_name,
                'research_group' => 'Mastozoología',
                'recorded_by' => $taxon->inventory_author,
                'individual_count' => $taxon->local_records_count ?: null,
                'reference' => $taxon->attribution,
                'match_type' => 'EXACT',
                'review_status' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('site_species');
        Schema::dropIfExists('sites');
    }
};
