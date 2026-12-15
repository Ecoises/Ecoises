<?php

namespace Tests\Feature;

use App\Jobs\EnrichSpeciesJob;
use App\Models\Site;
use App\Models\SiteSpecies;
use App\Models\Taxa;
use App\Services\Biodiversity\SiteChecklistService;
use App\Services\ExternalApi\GbifService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class SiteChecklistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('taxa', function (Blueprint $table): void {
            $table->id();
            $table->string('scientific_name')->unique();
            $table->string('scientific_name_authorship')->nullable();
            $table->string('specific_epithet')->nullable();
            $table->string('infraspecific_epithet')->nullable();
            $table->string('taxon_rank')->nullable();
            $table->string('taxonomic_status')->nullable();
            $table->string('common_name')->nullable();
            $table->string('gbif_taxon_key')->nullable()->unique();
            $table->string('accepted_gbif_taxon_key')->nullable();
            foreach (['kingdom', 'phylum', 'class', 'order_name', 'family', 'genus'] as $rank) {
                $table->string($rank)->nullable();
            }
            $table->string('sync_status')->default('pending');
            $table->timestamps();
        });

        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('radius_km', 6, 2)->default(5);
            $table->json('boundary')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Queue::fake();
    }

    private function service(array $details = []): SiteChecklistService
    {
        $gbif = Mockery::mock(GbifService::class);
        $gbif->shouldReceive('getSpeciesDetailsBatch')->andReturn($details);
        $this->app->instance(GbifService::class, $gbif);

        return $this->app->make(SiteChecklistService::class);
    }

    public function test_a_name_already_in_the_catalog_is_linked_without_asking_gbif(): void
    {
        Http::fake();
        $taxon = Taxa::create(['scientific_name' => 'Quiscalus lugubris', 'gbif_taxon_key' => '2484159']);

        $match = $this->service()->match('Quiscalus lugubris Swainson, 1838');

        $this->assertTrue($match['taxon']->is($taxon));
        $this->assertSame(SiteSpecies::REVIEW_APPROVED, $match['review_status']);
        Http::assertNothingSent();
    }

    public function test_a_sure_gbif_match_creates_the_species_and_queues_its_enrichment(): void
    {
        Http::fake(['api.gbif.org/*' => Http::response([
            'usageKey' => 2464899, 'matchType' => 'EXACT', 'confidence' => 99, 'rank' => 'SPECIES', 'status' => 'ACCEPTED',
        ])]);

        $match = $this->service(['2464899' => [
            'canonicalName' => 'Boa constrictor', 'rank' => 'SPECIES', 'taxonomicStatus' => 'ACCEPTED',
            'kingdom' => 'Animalia', 'class' => 'Squamata', 'family' => 'Boidae', 'genus' => 'Boa',
        ]])->match('Boa constrictor', ['kingdom' => 'Animalia']);

        $this->assertSame('Boa constrictor', $match['taxon']->scientific_name);
        $this->assertSame('2464899', (string) $match['taxon']->gbif_taxon_key);
        $this->assertSame('species', $match['taxon']->taxon_rank);
        $this->assertSame('constrictor', $match['taxon']->specific_epithet);
        $this->assertSame(SiteSpecies::REVIEW_APPROVED, $match['review_status']);
        Queue::assertPushed(EnrichSpeciesJob::class);
    }

    public function test_a_synonym_is_linked_to_its_accepted_species(): void
    {
        $accepted = Taxa::create(['scientific_name' => 'Bubulcus ibis', 'gbif_taxon_key' => '2480830']);
        Http::fake(['api.gbif.org/*' => Http::response([
            'usageKey' => 4408439, 'acceptedUsageKey' => 2480830, 'matchType' => 'EXACT', 'confidence' => 98, 'rank' => 'SPECIES', 'status' => 'SYNONYM',
        ])]);

        $match = $this->service()->match('Ardea ibis');

        $this->assertTrue($match['taxon']->is($accepted));
    }

    public function test_a_doubtful_match_waits_for_review(): void
    {
        Http::fake(['api.gbif.org/*' => Http::response([
            'usageKey' => 2482755, 'matchType' => 'FUZZY', 'confidence' => 95, 'rank' => 'SPECIES', 'status' => 'ACCEPTED',
        ])]);

        $match = $this->service()->match('Pitangus sulfuratus');

        $this->assertNull($match['taxon']);
        $this->assertSame('2482755', $match['gbif_taxon_key']);
        $this->assertSame(SiteSpecies::REVIEW_PENDING, $match['review_status']);
        $this->assertSame(0, Taxa::count());
    }

    public function test_a_gbif_key_already_used_by_another_species_becomes_its_accepted_name(): void
    {
        Taxa::create(['scientific_name' => 'Dacrymyces spathularius', 'gbif_taxon_key' => '12257826']);

        $twin = Taxa::create(['scientific_name' => 'Dacrymyces spathularia', 'gbif_taxon_key' => '12257826']);

        $this->assertNull($twin->gbif_taxon_key);
        $this->assertSame('12257826', (string) $twin->accepted_gbif_taxon_key);
    }

    public function test_the_site_knows_what_is_inside_and_what_is_nearby(): void
    {
        $site = Site::create([
            'slug' => 'unal-la-paz', 'name' => 'Sede La Paz', 'latitude' => 10.3897722, 'longitude' => -73.1985111, 'radius_km' => 5,
            'boundary' => ['type' => 'Polygon', 'coordinates' => [[
                [-73.2010, 10.3870], [-73.1950, 10.3870], [-73.1950, 10.3920], [-73.2010, 10.3920], [-73.2010, 10.3870],
            ]]],
        ]);

        $this->assertTrue($site->contains(10.3897, -73.1985));
        $this->assertFalse($site->contains(10.4000, -73.1985));
        $this->assertTrue($site->isNearby(10.4000, -73.1985));
        $this->assertFalse($site->isNearby(10.4770, -73.2500)); // Valledupar, ~11 km
    }
}
