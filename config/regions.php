<?php

/*
 * Departamentos donde se evalúa EcoIses: los de las nueve sedes de la
 * Universidad Nacional de Colombia. El código es el GADM de nivel 1 que usa
 * GBIF (gadmGid). Las especies de los departamentos prioritarios se
 * completan primero en los lotes en segundo plano.
 */

return [
    'departments' => [
        'COL.12_2' => ['name' => 'Cesar', 'campus' => 'Sede La Paz'],
        'COL.5_2' => ['name' => 'Bogotá D.C.', 'campus' => 'Sede Bogotá'],
        'COL.2_2' => ['name' => 'Antioquia', 'campus' => 'Sede Medellín'],
        'COL.8_2' => ['name' => 'Caldas', 'campus' => 'Sede Manizales'],
        'COL.31_2' => ['name' => 'Valle del Cauca', 'campus' => 'Sede Palmira'],
        'COL.1_2' => ['name' => 'Amazonas', 'campus' => 'Sede Amazonía'],
        'COL.3_2' => ['name' => 'Arauca', 'campus' => 'Sede Orinoquía'],
        'COL.27_1' => ['name' => 'San Andrés y Providencia', 'campus' => 'Sede Caribe'],
        'COL.22_2' => ['name' => 'Nariño', 'campus' => 'Sede Tumaco'],
    ],

    // Separados por coma. Se empieza por Cesar (piloto).
    'priority' => array_values(array_filter(explode(',', (string) env('ECOLOGY_PRIORITY_REGIONS', 'COL.12_2')))),
];
