<?php

/*
|--------------------------------------------------------------------------
| Modo piloto
|--------------------------------------------------------------------------
|
| Permite probar EcoIses en una sola sede sin tocar código. El sistema sigue
| siendo nacional: al apagar el piloto (PILOT_MODE=false) todo vuelve a ser
| general y no se borra nada.
|
|  - site: identificador (slug) de la sede en la tabla `sites`.
|  - enforcement:
|      soft  → la app arranca centrada en la sede, pero se puede explorar el resto.
|      hard  → el explorador queda fijo en el radio de la sede y no se aceptan
|              avistamientos fuera de él.
|  - allowed_email_domains: si tiene dominios (separados por coma), solo esas
|    cuentas pueden registrarse mientras dure el piloto (p. ej. unal.edu.co).
|
*/

return [
    'enabled' => (bool) env('PILOT_MODE', false),

    'site' => env('PILOT_SITE', 'unal-la-paz'),

    'enforcement' => in_array(env('PILOT_ENFORCEMENT', 'soft'), ['soft', 'hard'], true)
        ? env('PILOT_ENFORCEMENT', 'soft')
        : 'soft',

    'allowed_email_domains' => array_values(array_filter(array_map(
        fn (string $domain) => strtolower(trim($domain)),
        explode(',', (string) env('PILOT_ALLOWED_EMAIL_DOMAINS', ''))
    ))),
];
