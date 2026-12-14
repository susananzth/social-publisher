<?php

declare(strict_types=1);

namespace App\Filament\Resources\Campaigns;

use App\Enums\CampaignColor;
use App\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use App\Models\Brand;
use App\Models\Campaign;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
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

/** Campañas de la marca actual. */
final class CampaignResource extends Resource
{
    #[Override]
    protected static ?string $model = Campaign::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    #[Override]
    protected static ?string $navigationLabel = 'Campañas';

    #[Override]
    protected static ?string $modelLabel = 'campaña';

    #[Override]
    protected static ?string $slug = 'campanas';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nombre')
                ->required()
                ->maxLength(80)
                ->unique(ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule): Unique => $rule->where('brand_id', self::brand()->id)),
            Select::make('color')
                ->label('Color en el calendario')
                ->options(collect(CampaignColor::cases())->mapWithKeys(static fn (CampaignColor $color): array => [$color->value => $color->label()]))
                ->default(CampaignColor::Blue->value)
                ->required(),
            DatePicker::make('starts_on')->label('Desde'),
            DatePicker::make('ends_on')->label('Hasta')->afterOrEqual('starts_on'),
        ])->columns(2);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('brand')->withCount('posts'))
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable(),
                TextColumn::make('color')
                    ->label('Color')
                    ->badge()
                    ->formatStateUsing(static fn (CampaignColor $state): string => $state->label())
                    ->color(static fn (CampaignColor $state): string => match ($state) {
                        CampaignColor::Blue => 'info',
                        CampaignColor::Green => 'success',
                        CampaignColor::Amber => 'warning',
                        CampaignColor::Red => 'danger',
                        CampaignColor::Purple, CampaignColor::Pink => 'primary',
                        CampaignColor::Gray => 'gray',
                    }),
                TextColumn::make('starts_on')->label('Desde')->date('d M Y')->placeholder('—'),
                TextColumn::make('ends_on')->label('Hasta')->date('d M Y')->placeholder('—'),
                TextColumn::make('posts_count')->label('Publicaciones'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    #[Override]
    public static function getPages(): array
    {
        return ['index' => ManageCampaigns::route('/')];
    }

    private static function brand(): Brand
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand ? $brand : throw new LogicException('Las campañas solo se abren dentro de una marca.');
    }
}
