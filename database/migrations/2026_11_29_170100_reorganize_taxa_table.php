<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ordena la tabla `taxa` con los nombres de Darwin Core / GBIF y sin columnas muertas.
 *
 *  Nuevas    taxon_rank, taxonomic_status, accepted_gbif_taxon_key,
 *            specific_epithet, infraspecific_epithet (rellenas desde GBIF y el nombre).
 *  Renombra  taxon_author      → scientific_name_authorship (dwc:scientificNameAuthorship)
 *            observation_count → inat_observations_count (viene de iNaturalist, no de EcoIses)
 *  Tipos     gbif_taxon_key e inat_taxon_id pasan a entero; gbif_taxon_key es único.
 *            gbif_taxon_key se rellena con la clave de GBIF ya guardada en taxon_api_references.
 *  Quita     species (repetía el nombre científico), identification_count (nunca se usó),
 *            last_observed_at (guardaba la fecha de sincronización, no de una observación),
 *            conservation_status y sus 5 columnas de procedencia (1 valor en 8.000 filas;
 *            la conservación sale de colombia_species_lists e iucn_category),
 *            inventory_author, local_records_count y attribution (ya están en site_species).
 *
 * Antes de correrla hay que tener un respaldo: storage/app/backups/.
 */
return new class extends Migration
{
    private const DROPPED = [
        'species', 'identification_count', 'last_observed_at',
        'conservation_status', 'conservation_status_source', 'conservation_status_scope',
        'conservation_status_authority', 'conservation_status_url', 'conservation_status_synced_at',
        'inventory_author', 'local_records_count', 'attribution',
    ];

    public function up(): void
    {
        $mysql = DB::getDriverName() === 'mysql';

        Schema::table('taxa', function (Blueprint $table): void {
            $table->string('scientific_name_authorship')->nullable()->after('scientific_name');
            $table->string('taxon_rank', 20)->nullable()->after('scientific_name_authorship');
            $table->string('taxonomic_status', 20)->nullable()->after('taxon_rank');
            $table->string('specific_epithet', 100)->nullable()->after('genus');
            $table->string('infraspecific_epithet', 100)->nullable()->after('specific_epithet');
            $table->unsignedInteger('accepted_gbif_taxon_key')->nullable()->after('gbif_taxon_key')->index();
            $table->unsignedInteger('inat_observations_count')->default(0)->after('is_introduced');
        });

        DB::table('taxa')->update([
            'scientific_name_authorship' => DB::raw('taxon_author'),
            'inat_observations_count' => DB::raw('GREATEST(observation_count, 0)'),
        ]);

        if ($mysql) {
            // Última respuesta de GBIF species/match guardada por especie.
            DB::statement(<<<'SQL'
                UPDATE taxa t
                JOIN (
                    SELECT taxon_id, MAX(id) AS id FROM taxon_api_references
                    WHERE api_source = 'gbif' GROUP BY taxon_id
                ) last_ref ON last_ref.taxon_id = t.id
                JOIN taxon_api_references r ON r.id = last_ref.id
                SET
                    t.gbif_taxon_key = COALESCE(t.gbif_taxon_key,
                        IF(JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.matchType')) IN ('EXACT', 'FUZZY'),
                           JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.usageKey')), NULL)),
                    t.taxon_rank = IF(JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.matchType')) IN ('EXACT', 'FUZZY'),
                        LOWER(JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.rank'))), NULL),
                    t.taxonomic_status = IF(JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.matchType')) IN ('EXACT', 'FUZZY'),
                        LOWER(JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.status'))), NULL),
                    t.accepted_gbif_taxon_key = IF(JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.status')) = 'SYNONYM',
                        JSON_UNQUOTE(JSON_EXTRACT(r.data, '$.acceptedUsageKey')), NULL)
            SQL);

            // Epítetos a partir del nombre científico (ya guardado sin autor).
            DB::statement(<<<'SQL'
                UPDATE taxa SET
                    specific_epithet = IF(scientific_name LIKE '% %',
                        SUBSTRING_INDEX(SUBSTRING_INDEX(scientific_name, ' ', 2), ' ', -1), NULL),
                    infraspecific_epithet = IF(scientific_name LIKE '% % %',
                        SUBSTRING_INDEX(SUBSTRING_INDEX(scientific_name, ' ', 3), ' ', -1), NULL)
            SQL);

            // "cf.", "aff.", "sp." o un híbrido no son epítetos: el nombre es de rango incierto.
            DB::table('taxa')
                ->where(fn ($query) => $query
                    ->whereIn('specific_epithet', ['cf', 'cf.', 'aff', 'aff.', 'sp', 'sp.', 'spp', 'spp.', '×', 'x'])
                    ->orWhereRaw("specific_epithet NOT REGEXP '^[a-z][a-z-]+$'"))
                ->update(['specific_epithet' => null, 'infraspecific_epithet' => null]);
            DB::table('taxa')->whereRaw("infraspecific_epithet NOT REGEXP '^[a-z][a-z-]+$'")
                ->update(['infraspecific_epithet' => null]);

            DB::statement(<<<'SQL'
                UPDATE taxa SET taxon_rank = CASE
                    WHEN infraspecific_epithet IS NOT NULL THEN 'subspecies'
                    WHEN specific_epithet IS NOT NULL THEN 'species'
                    ELSE NULL END
                WHERE taxon_rank IS NULL
            SQL);

            // Claves de GBIF repetidas (una especie guardada con dos nombres, p. ej. una
            // grafía vieja): la conserva la que GBIF reconoce por ese nombre y la otra
            // pasa a apuntar a ella como nombre aceptado.
            $duplicates = DB::table('taxa')->select('gbif_taxon_key')->whereNotNull('gbif_taxon_key')
                ->groupBy('gbif_taxon_key')->havingRaw('COUNT(*) > 1')->pluck('gbif_taxon_key');
            foreach ($duplicates as $key) {
                $keeper = DB::table('taxa')->where('gbif_taxon_key', $key)
                    ->orderByRaw('taxonomic_status IS NULL')->orderBy('id')->value('id');
                DB::table('taxa')->where('gbif_taxon_key', $key)->where('id', '!=', $keeper)
                    ->update(['accepted_gbif_taxon_key' => $key, 'gbif_taxon_key' => null]);
            }
        }

        Schema::table('taxa', function (Blueprint $table): void {
            $table->dropIndex('taxa_scientific_name_index'); // repetía el índice único
            $table->dropIndex('taxa_observation_count_index');
            $table->dropIndex('taxa_gbif_taxon_key_index');
            $table->dropColumn(['taxon_author', 'observation_count', ...self::DROPPED]);
        });

        Schema::table('taxa', function (Blueprint $table): void {
            $table->unsignedInteger('gbif_taxon_key')->nullable()->change();
            $table->unsignedInteger('inat_taxon_id')->nullable()->change();
            $table->unique('gbif_taxon_key');
            $table->index('inat_observations_count');
            $table->index('taxon_rank');
        });

        // La misma clave de GBIF con el mismo tipo en las tablas que la usan.
        Schema::table('region_species', function (Blueprint $table): void {
            $table->unsignedInteger('gbif_taxon_key')->change();
        });

        DB::table('colombia_species_lists')->whereRaw("gbif_taxon_key NOT REGEXP '^[0-9]+$'")->update(['gbif_taxon_key' => null]);
        Schema::table('colombia_species_lists', function (Blueprint $table): void {
            $table->unsignedInteger('gbif_taxon_key')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Devuelve la forma de las columnas; los datos borrados están en el respaldo.
        Schema::table('colombia_species_lists', fn (Blueprint $table) => $table->string('gbif_taxon_key', 20)->nullable()->change());
        Schema::table('region_species', fn (Blueprint $table) => $table->string('gbif_taxon_key', 20)->change());

        Schema::table('taxa', function (Blueprint $table): void {
            $table->dropUnique(['gbif_taxon_key']);
            $table->dropIndex(['inat_observations_count']);
            $table->dropIndex(['taxon_rank']);
        });

        Schema::table('taxa', function (Blueprint $table): void {
            $table->string('gbif_taxon_key')->nullable()->index()->change();
            $table->string('inat_taxon_id')->nullable()->change();
            $table->string('taxon_author')->nullable();
            $table->integer('observation_count')->default(0)->index();
            $table->string('species', 100)->nullable();
            $table->integer('identification_count')->default(0);
            $table->timestamp('last_observed_at')->nullable();
            $table->enum('conservation_status', ['LC', 'NT', 'VU', 'EN', 'CR', 'EW', 'EX', 'DD', 'NE'])->nullable();
            $table->string('conservation_status_source', 50)->nullable();
            $table->string('conservation_status_scope', 20)->nullable();
            $table->string('conservation_status_authority')->nullable();
            $table->text('conservation_status_url')->nullable();
            $table->timestamp('conservation_status_synced_at')->nullable();
            $table->string('inventory_author')->nullable();
            $table->unsignedInteger('local_records_count')->default(0);
            $table->text('attribution')->nullable();
            $table->index('scientific_name');
        });

        DB::table('taxa')->update([
            'taxon_author' => DB::raw('scientific_name_authorship'),
            'observation_count' => DB::raw('inat_observations_count'),
            'species' => DB::raw("IF(specific_epithet IS NULL, NULL, CONCAT(genus, ' ', specific_epithet))"),
        ]);

        Schema::table('taxa', function (Blueprint $table): void {
            $table->dropColumn([
                'scientific_name_authorship', 'taxon_rank', 'taxonomic_status', 'specific_epithet',
                'infraspecific_epithet', 'accepted_gbif_taxon_key', 'inat_observations_count',
            ]);
        });
    }
};
