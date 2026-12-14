<?php

declare(strict_types=1);

return [
    // Conexión y cola propias (ver config/queue.php).
    'queue_connection' => env('PUBLISHING_QUEUE_CONNECTION', 'redis-publish'),
    'queue' => 'publishing',

    // Intentos en total (el primero incluido) antes de dejar la publicación como fallida.
    'max_attempts' => 3,

    // Segundos de espera antes del intento 2, 3…; el último valor se repite si hacen falta más.
    'backoff' => [60, 300, 900],

    // Minutos en "publicando" sin terminar tras los cuales se la da por interrumpida.
    'stuck_after_minutes' => 15,
];
