<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Enums\Network;
use App\Models\Post;

/**
 * Conector de una red social. Cada red (Facebook, Instagram, TikTok…) implementa esta interfaz;
 * el resto de la app no conoce los detalles de ninguna API.
 */
interface Publisher
{
    public function network(): Network;

    /** Qué tipos de contenido publica sola la red y cuáles van por modo asistido. */
    public function capabilities(): Capabilities;

    /**
     * Revisa la publicación contra las reglas de la red antes de programarla o publicarla.
     *
     * @return list<string> Problemas encontrados, en lenguaje para el usuario. Vacía si está bien.
     */
    public function validate(Post $post): array;

    /**
     * Publica en la red. Debe ser idempotente por `$post->idempotency_key`: repetir la llamada
     * con la misma clave no crea una segunda publicación.
     */
    public function publish(Post $post): PublishResult;

    /** Consulta en la red el estado de una publicación ya enviada (por ejemplo, un video en proceso). */
    public function status(Post $post): PublishResult;
}
