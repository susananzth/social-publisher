<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso por correo: te agregaron a una marca. Si la cuenta es nueva, trae el enlace para elegir la clave. */
final class MemberInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Brand $brand, public string $roleLabel, public string $url, public bool $newAccount) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(sprintf('Te agregaron a %s', $this->brand->name))
            ->line(sprintf('Ahora participas en %s con el rol de %s.', $this->brand->name, mb_strtolower($this->roleLabel)))
            ->line($this->newAccount ? 'Para entrar, elige tu clave con el botón de abajo.' : 'Ya puedes entrar con tu cuenta.')
            ->action($this->newAccount ? 'Elegir mi clave' : 'Abrir la marca', $this->url);
    }
}
