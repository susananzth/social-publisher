<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Pages;

use App\Actions\Members\InviteMember;
use App\Enums\BrandRole;
use App\Filament\Resources\Members\MemberResource;
use App\Models\Brand;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;
use LogicException;
use Override;

final class ManageMembers extends ManageRecords
{
    #[Override]
    protected static string $resource = MemberResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')
                ->label('Agregar miembro')
                ->visible(fn (): bool => MemberResource::canCreate())
                ->schema([
                    TextInput::make('email')->label('Correo')->email()->required(),
                    TextInput::make('name')->label('Nombre')->helperText('Solo si la persona aún no tiene cuenta.')->maxLength(120),
                    Select::make('role')->label('Rol')->options(MemberResource::roleOptions())->default(BrandRole::Editor->value)->required(),
                ])
                ->action(function (array $data): void {
                    $brand = Filament::getTenant();
                    if (! $brand instanceof Brand) {
                        throw new LogicException('El equipo solo se abre dentro de una marca.');
                    }
                    $name = $data['name'] ?? null;

                    try {
                        resolve(InviteMember::class)->handle($brand, is_string($data['email'] ?? null) ? $data['email'] : '', BrandRole::from(is_string($data['role'] ?? null) ? $data['role'] : ''), is_string($name) ? $name : null, static fn (User $user, ?string $token): string => $token === null ? Filament::getUrl($brand) ?? url('/') : Filament::getResetPasswordUrl($token, $user));
                    } catch (ValidationException $validationException) {
                        Notification::make()->danger()->title($validationException->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Miembro agregado: le llegó un correo.')->send();
                }),
        ];
    }
}
