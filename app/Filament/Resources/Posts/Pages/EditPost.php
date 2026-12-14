<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\Pages;

use App\Actions\Posts\TransitionPost;
use App\Enums\PostStatus;
use App\Exceptions\InvalidPostTransition;
use App\Filament\Resources\Posts\Pages\Concerns\HandlesPostMedia;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Override;

final class EditPost extends EditRecord
{
    use HandlesPostMedia;

    #[Override]
    protected static string $resource = PostResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $post = $this->record;
        throw_unless($post instanceof Post, LogicException::class);

        $data['media'] = $post->media->map(static fn ($asset): array => ['asset' => $asset->id])->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(Gate::allows('update', $this->post()), 403);

        return $this->extractMedia($data);
    }

    protected function afterSave(): void
    {
        $post = $this->record;
        throw_unless($post instanceof Post, LogicException::class);

        $this->syncMedia($post);
    }

    /** @return array<Action|ActionGroup> */
    #[Override]
    protected function getFormActions(): array
    {
        return Gate::allows('update', $this->post()) ? parent::getFormActions() : [];
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            $this->transitionAction('review', 'Enviar a revisión', PostStatus::InReview, 'info'),
            $this->transitionAction('approve', 'Aprobar', PostStatus::Approved, 'success'),
            $this->transitionAction('schedule', 'Programar', PostStatus::Scheduled, 'primary'),
            $this->transitionAction('draft', 'Volver a borrador', PostStatus::Draft, 'gray'),
            DeleteAction::make(),
        ];
    }

    private function transitionAction(string $name, string $label, PostStatus $to, string $color): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->requiresConfirmation()
            ->visible(fn (): bool => $this->post()->status->canTransitionTo($to)
                && Gate::allows('transition', [$this->post(), $to]))
            ->action(function (TransitionPost $transition) use ($to): void {
                try {
                    $transition->handle($this->post(), $to);
                } catch (InvalidPostTransition $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                $this->refreshFormData(['status', 'scheduled_at']);
                Notification::make()->title('La publicación ahora está: '.mb_strtolower($to->label()).'.')->success()->send();
            });
    }

    private function post(): Post
    {
        $post = $this->record;
        throw_unless($post instanceof Post, LogicException::class);

        return $post;
    }
}
