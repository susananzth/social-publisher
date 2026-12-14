<?php

declare(strict_types=1);

namespace App\Filament\Resources\HashtagGroups;

use App\Actions\Posts\NormalizeHashtags;
use App\Filament\Resources\HashtagGroups\Pages\ManageHashtagGroups;
use App\Models\Brand;
use App\Models\HashtagGroup;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use LogicException;
use Override;

/** Grupos de hashtags de la marca actual. */
final class HashtagGroupResource extends Resource
{
    #[Override]
    protected static ?string $model = HashtagGroup::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    #[Override]
    protected static ?string $navigationLabel = 'Grupos de hashtags';

    #[Override]
    protected static ?string $modelLabel = 'grupo de hashtags';

    #[Override]
    protected static ?string $pluralModelLabel = 'grupos de hashtags';

    #[Override]
    protected static ?string $slug = 'hashtags';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nombre')
                ->required()
                ->maxLength(80)
                ->unique(ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule): Unique => $rule->where('brand_id', self::brand()->id)),
            TagsInput::make('hashtags')
                ->label('Hashtags')
                ->helperText('Escribe cada uno y pulsa Enter, coma o espacio. El # es opcional.')
                ->splitKeys([',', ' '])
                ->required()
                // Siempre sin "#", sin repetidos y sin signos, escriba lo que escriba la persona.
                ->dehydrateStateUsing(static fn (mixed $state): array => resolve(NormalizeHashtags::class)->handle(is_array($state) ? $state : [])),
        ])->columns(1);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('brand'))
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable(),
                TextColumn::make('hashtags')
                    ->label('Hashtags')
                    ->formatStateUsing(static fn (string $state): string => '#'.$state)
                    ->badge()
                    ->limitList(6),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    #[Override]
    public static function getPages(): array
    {
        return ['index' => ManageHashtagGroups::route('/')];
    }

    private static function brand(): Brand
    {
        $brand = Filament::getTenant();
        throw_unless($brand instanceof Brand, LogicException::class);

        return $brand;
    }
}
