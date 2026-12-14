<?php

declare(strict_types=1);

// Solo lo que cambia respecto de Livewire: el resto viene de su configuración por defecto.
return [
    /*
     * Subidas temporales: con LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=media, el navegador sube
     * directo al bucket con una URL firmada (no pasa por PHP). Las que nadie guarda las borra
     * la regla de ciclo de vida del bucket (`media:prepare-bucket`) a las 24 horas.
     */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        // Tope general (en KB). El límite real por red y tipo lo valida MediaRequirements.
        'rules' => ['required', 'file', 'max:'.(int) env('MEDIA_MAX_UPLOAD_KB', 1_048_576)],
        'directory' => 'livewire-tmp',
        'middleware' => 'throttle:60,1',
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'webp', 'jpg', 'jpeg', 'mp4', 'mov',
        ],
        // Un video grande en una conexión lenta tarda más que los 5 minutos por defecto.
        'max_upload_time' => 30,
        // En S3 no aplica: la limpieza la hace la regla del bucket.
        'cleanup' => true,
    ],
];
