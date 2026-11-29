<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas creadas al inicio del proyecto que ningún código usa:
 *  - api_configurations: configuración que nunca se leyó (los servicios usan config/services.php).
 *  - api_usage_stats, educational_resources, user_resource_interactions, user_follows: vacías.
 *
 * El esquema original queda en las migraciones de 2025_08_21 (o en el volcado del esquema).
 */
return new class extends Migration
{
    private const TABLES = [
        'user_resource_interactions',
        'educational_resources',
        'user_follows',
        'api_usage_stats',
        'api_configurations',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás automática: se recuperan desde el respaldo de la base si hiciera falta.
    }
};
