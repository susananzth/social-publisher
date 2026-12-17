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

    // Retención (política de medios del plan). Cifras provisionales hasta definir los planes.
    // 0 desactiva cada regla (por ejemplo, en una instalación autoalojada).
    'retention' => [
        // Días después de publicar en que se borra el original (quedan la miniatura y el registro).
        'published_days' => (int) env('MEDIA_RETENTION_PUBLISHED_DAYS', 30),
        // Días en que caduca un archivo que ninguna publicación usa.
        'unused_days' => (int) env('MEDIA_RETENTION_UNUSED_DAYS', 60),
        // Días de aviso antes de que caduque.
        'warn_days' => (int) env('MEDIA_RETENTION_WARN_DAYS', 7),
        // Horas tras las que un archivo del bucket que ningún registro usa se borra (red de seguridad).
        'orphan_hours' => (int) env('MEDIA_RETENTION_ORPHAN_HOURS', 48),
    ],

    // Cuota de medios por marca, en MB (la marca puede tener la suya). 0 = sin límite.
    'quota_mb' => (int) env('MEDIA_QUOTA_MB', 5_120),
];
