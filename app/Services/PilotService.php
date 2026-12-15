<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Str;

/**
 * Lee la configuración del modo piloto (config/pilot.php) y la sede activa.
 * Todo el código que restringe la app a la sede pasa por aquí, así apagar el
 * piloto es cambiar una variable de entorno.
 */
class PilotService
{
    private ?Site $site = null;

    private bool $resolved = false;

    public function site(): ?Site
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $this->site = config('pilot.enabled')
                ? Site::where('slug', config('pilot.site'))->where('is_active', true)->first()
                : null;
        }

        return $this->site;
    }

    public function active(): bool
    {
        return $this->site() !== null;
    }

    public function enforced(): bool
    {
        return $this->active() && config('pilot.enforcement') === 'hard';
    }

    /** ¿El punto cae fuera de la zona del piloto? Solo cuenta con el piloto en modo estricto. */
    public function outsideZone(?float $latitude, ?float $longitude): bool
    {
        if (! $this->enforced() || $latitude === null || $longitude === null) {
            return false;
        }

        return ! $this->site()->isNearby($latitude, $longitude);
    }

    /** ¿Ese correo puede registrarse mientras dure el piloto? */
    public function allowsEmail(string $email): bool
    {
        $domains = config('pilot.allowed_email_domains', []);
        if (! $this->active() || $domains === []) {
            return true;
        }

        $domain = Str::lower(Str::after($email, '@'));

        return collect($domains)->contains(fn (string $allowed) => $domain === $allowed || Str::endsWith($domain, '.'.$allowed));
    }

    /**
     * Lo que la app necesita saber del piloto.
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        $site = $this->site();

        return [
            'enabled' => $site !== null,
            'enforcement' => $site ? config('pilot.enforcement') : null,
            'restricted_registration' => $site && config('pilot.allowed_email_domains', []) !== [],
            'site' => $site ? [
                'slug' => $site->slug,
                'name' => $site->name,
                'institution' => $site->institution,
                'latitude' => $site->latitude,
                'longitude' => $site->longitude,
                'radius_km' => $site->radius_km,
                'boundary' => $site->boundary,
            ] : null,
        ];
    }
}
