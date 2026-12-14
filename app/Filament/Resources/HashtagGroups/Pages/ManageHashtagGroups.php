<?php

declare(strict_types=1);

namespace App\Filament\Resources\HashtagGroups\Pages;

use App\Filament\Resources\HashtagGroups\HashtagGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Override;

final class ManageHashtagGroups extends ManageRecords
{
    #[Override]
    protected static string $resource = HashtagGroupResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nuevo grupo')];
    }
}
