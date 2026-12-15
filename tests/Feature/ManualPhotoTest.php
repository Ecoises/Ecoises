<?php

namespace Tests\Feature;

use App\Models\Taxa;
use App\Models\TaxonApiReference;
use App\Services\Biodiversity\ManualPhotoService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPhotoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        Schema::create('taxa', function (Blueprint $table): void {
            $table->id();
            $table->string('scientific_name')->unique();
            $table->string('specific_epithet')->nullable();
            $table->string('infraspecific_epithet')->nullable();
            $table->string('scientific_name_authorship')->nullable();
            $table->timestamps();
        });

        Schema::create('taxon_api_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('taxon_id');
            $table->string('api_source');
            $table->string('external_id')->nullable();
            $table->string('api_url')->nullable();
            $table->decimal('confidence_score', 3, 2)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->json('data')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_an_uploaded_photo_wins_over_inaturalist_and_can_be_removed(): void
    {
        $taxon = Taxa::create(['scientific_name' => 'Gonopterodendron arboreum']);
        TaxonApiReference::create(['taxon_id' => $taxon->id, 'api_source' => 'inaturalist', 'external_id' => '1', 'data' => ['default_photo' => ['url' => 'https://inat/x.jpg', 'medium_url' => 'https://inat/x.jpg']]]);
        Storage::disk('public')->put('species/photos/guayacan.jpg', 'jpg');

        $photos = app(ManualPhotoService::class);
        $photos->save($taxon, 'species/photos/guayacan.jpg', 'Carlos Mejía', 'CC-BY', 'https://example.org');

        $photo = $taxon->fresh()->load('apiReferences')->enriched_data['default_photo'];
        $this->assertStringEndsWith('species/photos/guayacan.jpg', $photo['medium_url']);
        $this->assertSame('(c) Carlos Mejía, CC BY', $photo['attribution']);
        $this->assertTrue($photo['manual']);

        // El explorador también la usa y deja de mostrar la del género.
        $cards = $photos->overrideCards([['id' => $taxon->id, 'default_photo' => null, 'photo_scope' => ['rank' => 'genus', 'name' => 'Gonopterodendron']]]);
        $this->assertSame($photo['medium_url'], $cards[0]['default_photo']['url']);
        $this->assertArrayNotHasKey('photo_scope', $cards[0]);

        $photos->remove($taxon->fresh());
        Storage::disk('public')->assertMissing('species/photos/guayacan.jpg');
        $this->assertSame('https://inat/x.jpg', $taxon->fresh()->load('apiReferences')->enriched_data['default_photo']['url']);
    }
}
