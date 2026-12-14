<?php

declare(strict_types=1);

return [
    // Binarios de ffmpeg (vienen en la imagen de Docker).
    'ffmpeg' => env('MEDIA_FFMPEG_PATH', 'ffmpeg'),
    'ffprobe' => env('MEDIA_FFPROBE_PATH', 'ffprobe'),

    // Segundos máximos para convertir un video (el trabajo de la cola tiene un margen mayor).
    'convert_timeout' => (int) env('MEDIA_CONVERT_TIMEOUT', 1800),

    // Conexión y cola propias: un video largo no frena las publicaciones (ver config/queue.php).
    'queue_connection' => env('MEDIA_QUEUE_CONNECTION', 'redis-media'),
    'queue' => 'media',

    // Tope por archivo al subir, en KB (1 GB). También lo usa config/livewire.php.
    'max_upload_kb' => (int) env('MEDIA_MAX_UPLOAD_KB', 1_048_576),

    // Ancho de las miniaturas, en píxeles.
    'thumbnail_width' => 480,
];
