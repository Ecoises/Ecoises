<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Services\PilotService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PilotModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('institution')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('radius_km', 6, 2)->default(5);
            $table->json('boundary')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Site::create(['slug' => 'unal-la-paz', 'name' => 'Sede La Paz', 'latitude' => 10.3897722, 'longitude' => -73.1985111, 'radius_km' => 5]);
    }

    private function pilot(array $config): PilotService
    {
        config(['pilot' => array_merge(['enabled' => true, 'site' => 'unal-la-paz', 'enforcement' => 'soft', 'allowed_email_domains' => []], $config)]);

        return new PilotService;
    }

    public function test_without_pilot_nothing_is_restricted(): void
    {
        $pilot = $this->pilot(['enabled' => false, 'enforcement' => 'hard', 'allowed_email_domains' => ['unal.edu.co']]);

        $this->assertFalse($pilot->active());
        $this->assertFalse($pilot->outsideZone(4.6, -74.08));
        $this->assertTrue($pilot->allowsEmail('alguien@gmail.com'));
        $this->assertNull($pilot->present()['site']);
    }

    public function test_soft_pilot_centers_the_app_but_does_not_block(): void
    {
        $pilot = $this->pilot([]);

        $this->assertTrue($pilot->active());
        $this->assertFalse($pilot->enforced());
        $this->assertFalse($pilot->outsideZone(4.6, -74.08));
        $this->assertSame('unal-la-paz', $pilot->present()['site']['slug']);
    }

    public function test_hard_pilot_rejects_points_outside_the_radius(): void
    {
        $pilot = $this->pilot(['enforcement' => 'hard']);

        $this->assertFalse($pilot->outsideZone(10.39, -73.20));
        $this->assertTrue($pilot->outsideZone(4.6, -74.08)); // Bogotá
    }

    public function test_registration_can_be_limited_to_institutional_email(): void
    {
        $pilot = $this->pilot(['allowed_email_domains' => ['unal.edu.co']]);

        $this->assertTrue($pilot->allowsEmail('estudiante@unal.edu.co'));
        $this->assertTrue($pilot->allowsEmail('profe@lapaz.unal.edu.co'));
        $this->assertFalse($pilot->allowsEmail('alguien@gmail.com'));
        $this->assertFalse($pilot->allowsEmail('truco@unal.edu.co.evil.com'));
    }

    public function test_app_config_endpoint_reports_the_pilot(): void
    {
        config(['pilot.enabled' => true, 'pilot.site' => 'unal-la-paz', 'pilot.enforcement' => 'hard']);

        $this->getJson('/api/app-config')
            ->assertOk()
            ->assertJsonPath('data.pilot.enabled', true)
            ->assertJsonPath('data.pilot.enforcement', 'hard')
            ->assertJsonPath('data.pilot.site.name', 'Sede La Paz');
    }
}
