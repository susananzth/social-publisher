<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Models\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso por correo: archivos que ninguna publicación usa van a caducar pronto. */
final class MediaExpiring extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Brand $brand, public int $count, public int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(sprintf('Archivos de %s que van a caducar', $this->brand->name))
            ->line(trans_choice(
                '{1} Un archivo de :brand no se usa en ninguna publicación y se borrará en unos :days días.|[2,*] :count archivos de :brand no se usan en ninguna publicación y se borrarán en unos :days días.',
                $this->count,
                ['count' => $this->count, 'brand' => $this->brand->name, 'days' => $this->days],
            ))
            ->line('Para conservarlos, úsalos en una publicación o descárgalos antes.')
            ->action('Abrir la biblioteca', MediaAssetResource::getUrl(tenant: $this->brand));
    }
}
