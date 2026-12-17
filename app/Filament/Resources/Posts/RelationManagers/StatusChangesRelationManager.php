<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\RelationManagers;

use App\Enums\PostStatus;
use App\Models\Post;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Historial de estados de la publicación, de solo lectura: lo escribe el sistema. */
final class StatusChangesRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'statusChanges';

    #[Override]
    protected static ?string $title = 'Historial de estados';

    #[Override]
    public function isReadOnly(): bool
    {
        return true;
    }

    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->exists;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('Cuándo')->dateTime('d/m/Y H:i:s')->timezone($this->timezone()),
                TextColumn::make('from_status')
                    ->label('De')
                    ->formatStateUsing(static fn (PostStatus $state): string => $state->label())
                    ->placeholder('Creada'),
                TextColumn::make('to_status')
                    ->label('A')
                    ->badge()
                    ->formatStateUsing(static fn (PostStatus $state): string => $state->label()),
                TextColumn::make('user.name')->label('Quién')->default('Sistema'),
            ]);
    }

    private function timezone(): string
    {
        $post = $this->getOwnerRecord();

        return $post instanceof Post ? $post->brand->timezone : config()->string('app.timezone');
    }
}
