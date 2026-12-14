<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/** Aviso por correo: una publicación falló del todo o necesita que alguien la publique a mano. */
final class PostNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Post $post) {}

    /** Avisa a quien la creó y a quienes administran la marca. */
    public static function send(Post $post): void
    {
        $admins = $post->brand->members()->wherePivot('role', BrandRole::Admin)->get();
        $author = $post->author;

        if ($author instanceof User) {
            $admins->push($author);
        }

        $recipients = $admins->unique('id')->values();

        NotificationFacade::send($recipients, new self($post));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $manual = $this->post->status === PostStatus::ManualActionRequired;
        $account = $this->post->socialAccount;

        return (new MailMessage)
            ->subject($manual ? 'Una publicación necesita que la publiques a mano' : 'Una publicación no se pudo publicar')
            ->line(sprintf(
                '%s de %s%s.',
                $manual ? 'Requiere acción manual' : 'Falló',
                $this->post->brand->name,
                $account === null ? '' : ' en '.$account->network->label(),
            ))
            ->line((string) $this->post->last_error)
            ->action('Abrir la publicación', PostResource::getUrl('edit', ['record' => $this->post], tenant: $this->post->brand));
    }
}
