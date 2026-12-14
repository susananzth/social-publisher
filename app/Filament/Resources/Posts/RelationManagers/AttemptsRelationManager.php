<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\RelationManagers;

use App\Enums\PublishOutcome;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Historial de intentos de publicar, de solo lectura: lo escribe el sistema. */
final class AttemptsRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'publishAttempts';

    #[Override]
    protected static ?string $title = 'Intentos de publicación';

    #[Override]
    public function isReadOnly(): bool
    {
        return true;
    }

    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->exists && $ownerRecord->getAttribute('attempts') > 0;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('number', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('number')->label('N.º'),
                TextColumn::make('started_at')->label('Inicio')->dateTime('d/m/Y H:i:s')->timezone($this->timezone()),
                TextColumn::make('outcome')
                    ->label('Resultado')
                    ->badge()
                    ->formatStateUsing(static fn (PublishOutcome $state): string => match ($state) {
                        PublishOutcome::Published => 'Publicada',
                        PublishOutcome::Failed => 'Falló',
                        PublishOutcome::NeedsManualAction => 'Acción manual',
                    })
                    ->color(static fn (PublishOutcome $state): string => match ($state) {
                        PublishOutcome::Published => 'success',
                        PublishOutcome::Failed => 'danger',
                        PublishOutcome::NeedsManualAction => 'warning',
                    }),
                IconColumn::make('retryable')->label('Se reintentó')->boolean(),
                TextColumn::make('message')->label('Detalle')->placeholder('—')->wrap(),
            ]);
    }

    private function timezone(): string
    {
        $post = $this->getOwnerRecord();

        return $post instanceof \App\Models\Post ? $post->brand->timezone : config()->string('app.timezone');
    }
}
