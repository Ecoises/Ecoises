<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Especies registradas en GBIF por departamento (código GADM). Sirve para
 * priorizar los lotes en segundo plano y medir la cobertura por región.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('region_species', function (Blueprint $table) {
            $table->id();
            $table->string('region_code', 20);
            $table->string('gbif_taxon_key', 20);
            $table->foreignId('taxon_id')->nullable()->constrained('taxa')->nullOnDelete();
            $table->unsignedInteger('occurrences')->default(0);
            $table->timestamps();

            $table->unique(['region_code', 'gbif_taxon_key']);
            $table->index(['taxon_id', 'region_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('region_species');
    }
};
