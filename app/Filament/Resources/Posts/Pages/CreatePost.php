<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\Pages;

use App\Filament\Resources\Posts\Pages\Concerns\HandlesPostMedia;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use Filament\Resources\Pages\CreateRecord;
use LogicException;
use Override;

final class CreatePost extends CreateRecord
{
    use HandlesPostMedia;

    #[Override]
    protected static string $resource = PostResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $this->extractMedia($data);
    }

    protected function afterCreate(): void
    {
        $post = $this->record;
        throw_unless($post instanceof Post, LogicException::class);

        $this->syncMedia($post);
    }
}
