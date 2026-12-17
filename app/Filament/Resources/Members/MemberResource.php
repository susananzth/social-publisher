<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members;

use App\Enums\BrandRole;
use App\Filament\Resources\Members\Pages\ManageMembers;
use App\Models\Membership;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Override;

/** Equipo de la marca actual: quién participa y con qué rol. */
final class MemberResource extends Resource
{
    #[Override]
    protected static ?string $model = Membership::class;

    #[Override]
    protected static ?string $tenantOwnershipRelationshipName = 'brand';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    #[Override]
    protected static ?string $navigationLabel = 'Equipo';

    #[Override]
    protected static ?string $modelLabel = 'miembro';

    #[Override]
    protected static ?string $slug = 'equipo';

    /** @return array<string, string> */
    public static function roleOptions(): array
    {
        return collect(BrandRole::cases())->mapWithKeys(static fn (BrandRole $role): array => [$role->value => $role->label()])->all();
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('role')
                ->label('Rol')
                ->options(self::roleOptions())
                ->required()
                ->rule(static fn (?Membership $record): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if ($record?->isLastAdmin() && $value !== BrandRole::Admin->value) {
                        $fail('La marca necesita al menos un administrador.');
                    }
                }),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('user')->orderBy('id'))
            ->columns([
                TextColumn::make('user.name')->label('Nombre'),
                TextColumn::make('user.email')->label('Correo'),
                TextColumn::make('role')->label('Rol')->badge()->formatStateUsing(static fn (BrandRole $state): string => $state->label()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->modalHeading('Quitar de la marca')->label('Quitar')]);
    }

    #[Override]
    public static function getPages(): array
    {
        return ['index' => ManageMembers::route('/')];
    }
}
