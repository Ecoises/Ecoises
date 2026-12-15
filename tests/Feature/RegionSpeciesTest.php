<?php

namespace Tests\Feature;

use App\Models\RegionSpecies;
use App\Models\Taxa;
use App\Services\Biodiversity\RegionSpeciesService;
use App\Services\ExternalApi\GbifService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class RegionSpeciesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('taxa', function (Blueprint $table): void {
            $table->id();
            $table->string('scientific_name')->unique();
            $table->string('specific_epithet')->nullable();
            $table->string('infraspecific_epithet')->nullable();
            $table->string('scientific_name_authorship')->nullable();
            $table->string('common_name')->nullable();
            $table->string('gbif_taxon_key')->nullable();
            foreach (['kingdom', 'phylum', 'class', 'order_name', 'family', 'genus'] as $rank) {
                $table->string($rank)->nullable();
            }
            $table->string('sync_status')->default('pending');
            $table->integer('inat_observations_count')->default(0);
            $table->timestamps();
        });

        Schema::create('region_species', function (Blueprint $table): void {
            $table->id();
            $table->string('region_code', 20);
            $table->string('gbif_taxon_key', 20);
            $table->foreignId('taxon_id')->nullable();
            $table->unsignedInteger('occurrences')->default(0);
            $table->timestamps();
            $table->unique(['region_code', 'gbif_taxon_key']);
        });
    }

    public function test_import_links_known_species_and_creates_the_missing_ones(): void
    {
        $known = Taxa::create(['scientific_name' => 'Coragyps atratus', 'gbif_taxon_key' => '2481920']);

        $gbif = Mockery::mock(GbifService::class);
        $gbif->shouldReceive('searchSpeciesByDepartment')->with('COL.12_2')->andReturn([
            'success' => true,
            'data' => ['buckets' => [
                ['species_key' => '2481920', 'occurrence_count' => 2998],
                ['species_key' => '5420380', 'occurrence_count' => 1869],
            ]],
        ]);
        $gbif->shouldReceive('getSpeciesDetailsBatch')->with(['5420380'])->andReturn([
            '5420380' => ['canonicalName' => 'Triplaris americana', 'kingdom' => 'Plantae', 'family' => 'Polygonaceae', 'genus' => 'Triplaris'],
        ]);
        $this->app->instance(GbifService::class, $gbif);

        $result = app(RegionSpeciesService::class)->import('COL.12_2');

        $this->assertSame(['species' => 2, 'linked' => 1, 'created' => 1], $result);
        $this->assertSame($known->id, RegionSpecies::where('gbif_taxon_key', '2481920')->value('taxon_id'));

        $created = Taxa::where('scientific_name', 'Triplaris americana')->first();
        $this->assertSame('Polygonaceae', $created->family);
        $this->assertSame('pending', $created->sync_status);
        $this->assertSame($created->id, RegionSpecies::where('gbif_taxon_key', '5420380')->value('taxon_id'));
        $this->assertSame('Cesar', RegionSpecies::regionName('COL.12_2'));
    }

    public function test_species_of_priority_departments_go_first(): void
    {
        config(['regions.priority' => ['COL.12_2']]);
        $popular = Taxa::create(['scientific_name' => 'Pitangus sulphuratus', 'inat_observations_count' => 900]);
        $fromCesar = Taxa::create(['scientific_name' => 'Gonopterodendron arboreum', 'inat_observations_count' => 10]);
        RegionSpecies::create(['region_code' => 'COL.12_2', 'gbif_taxon_key' => '1', 'taxon_id' => $fromCesar->id]);

        $order = Taxa::query()->priorityRegionsFirst()->orderByDesc('inat_observations_count')->pluck('id')->all();

        $this->assertSame([$fromCesar->id, $popular->id], $order);
    }
}
