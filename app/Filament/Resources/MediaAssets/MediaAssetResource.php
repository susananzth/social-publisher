<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAssets;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Filament\Resources\MediaAssets\Pages\ManageMediaAssets;
use App\Models\MediaAsset;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Override;

/** Biblioteca de medios de la marca actual. */
final class MediaAssetResource extends Resource
{
    #[Override]
    protected static ?string $model = MediaAsset::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    #[Override]
    protected static ?string $navigationLabel = 'Biblioteca';

    #[Override]
    protected static ?string $modelLabel = 'archivo';

    #[Override]
    protected static ?string $pluralModelLabel = 'biblioteca de medios';

    #[Override]
    protected static ?string $slug = 'biblioteca';

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            // La política de cada fila pregunta por la marca y si el archivo está en uso.
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('brand')->withExists('posts'))
            // Mientras algo se procesa, la lista se refresca sola.
            ->poll(static fn (): ?string => MediaAsset::query()->where('status', MediaStatus::Processing)->exists() ? '5s' : null)
            ->columns([
                ImageColumn::make('thumbnail_path')
                    ->label('')
                    ->disk(MediaAsset::DISK)
                    ->visibility('private')
                    ->imageHeight(64),
                TextColumn::make('original_name')
                    ->label('Archivo')
                    ->searchable()
                    ->limit(40)
                    ->description(static fn (MediaAsset $record): ?string => $record->isPruned()
                        ? 'Original borrado tras publicar; queda la miniatura.'
                        : $record->error),
                TextColumn::make('kind')
                    ->label('Tipo')
                    ->formatStateUsing(static fn (MediaKind $state): string => $state->label())
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (MediaStatus $state): string => $state->label())
                    ->color(static fn (MediaStatus $state): string => $state->color()),
                TextColumn::make('width')
                    ->label('Medidas')
                    ->formatStateUsing(static fn (MediaAsset $record): string => sprintf('%d × %d', $record->width, $record->height))
                    ->placeholder('—'),
                TextColumn::make('duration_ms')
                    ->label('Duración')
                    ->formatStateUsing(static fn (int $state): string => gmdate($state >= 3_600_000 ? 'G:i:s' : 'i:s', intdiv($state, 1000)))
                    ->placeholder('—'),
                TextColumn::make('size_bytes')
                    ->label('Peso')
                    ->formatStateUsing(static fn (int $state): string => Number::fileSize($state, precision: 1))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Subido')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Tipo')
                    ->options(collect(MediaKind::cases())->mapWithKeys(static fn (MediaKind $kind): array => [$kind->value => $kind->label()])),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(collect(MediaStatus::cases())->mapWithKeys(static fn (MediaStatus $status): array => [$status->value => $status->label()])),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Ver')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(static fn (MediaAsset $record): string => Storage::disk(MediaAsset::DISK)->temporaryUrl($record->path, now()->addMinutes(30)))
                    ->openUrlInNewTab()
                    ->visible(static fn (MediaAsset $record): bool => $record->status === MediaStatus::Ready && ! $record->isPruned()),
                DeleteAction::make(),
            ]);
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ManageMediaAssets::route('/'),
        ];
    }
}
