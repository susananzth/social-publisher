<?php

declare(strict_types=1);

return [
    /*
     * Edición del producto: "agency" (varias marcas) o "personal" (una sola marca).
     * Un solo código para las tres modalidades; ver la interfaz de cada edición.
     */
    'edition' => env('APP_EDITION', 'agency'),

    /*
     * Correos con acceso a Horizon y Pulse (lista separada por comas).
     * Temporal hasta tener roles de plataforma.
     */
    'admin_emails' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),
];
