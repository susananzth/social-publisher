<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAssets\Pages;

use App\Actions\Media\AddMediaToLibrary;
use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use LogicException;
use Override;

final class ManageMediaAssets extends ManageRecords
{
    /** Archivos por subida. */
    public const int MAX_FILES = 20;

    #[Override]
    protected static string $resource = MediaAssetResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Subir archivos')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize('create', MediaAsset::class)
                ->modalSubmitActionLabel('Agregar a la biblioteca')
                ->schema([
                    FileUpload::make('files')
                        ->label('Imágenes, GIF o videos')
                        ->helperText('Se revisan y, si hace falta, se convierten al formato que aceptan las redes.')
                        ->multiple()
                        ->maxFiles(self::MAX_FILES)
                        ->disk(MediaAsset::DISK)
                        ->directory(static fn (): string => MediaAsset::directoryFor(self::brand()).'/uploads')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/*', 'video/*'])
                        ->maxSize(config()->integer('media.max_upload_kb'))
                        ->storeFileNamesIn('names')
                        ->required(),
                ])
                ->action(static function (array $data, AddMediaToLibrary $add): void {
                    /** @var list<string> $paths */
                    $paths = $data['files'];
                    /** @var array<string, string> $names */
                    $names = $data['names'] ?? [];
                    $user = auth()->user();

                    $assets = $add->handle(
                        self::brand(),
                        $user instanceof User ? $user : null,
                        array_combine($paths, array_map(static fn (string $path): string => $names[$path] ?? basename($path), $paths)),
                    );

                    Notification::make()
                        ->title(trans_choice('{1} Se agregó :count archivo; se está procesando.|[2,*] Se agregaron :count archivos; se están procesando.', count($assets), ['count' => count($assets)]))
                        ->success()
                        ->send();
                }),
        ];
    }

    private static function brand(): Brand
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand ? $brand : throw new LogicException('La biblioteca solo se abre dentro de una marca.');
    }
}
