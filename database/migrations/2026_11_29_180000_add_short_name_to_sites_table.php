<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre corto de la sede para la etiqueta de las tarjetas del explorador
 * (p. ej. "UNAL de La Paz").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->string('short_name', 40)->nullable()->after('name');
        });

        DB::table('sites')->where('slug', 'unal-la-paz')->update(['short_name' => 'UNAL de La Paz']);
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->dropColumn('short_name');
        });
    }
};
