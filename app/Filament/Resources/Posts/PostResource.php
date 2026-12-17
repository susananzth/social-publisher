<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts;

use App\Enums\MediaStatus;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Enums\PublishMode;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Posts\RelationManagers\AttemptsRelationManager;
use App\Filament\Resources\Posts\RelationManagers\StatusChangesRelationManager;
use App\Models\Brand;
use App\Models\HashtagGroup;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Publishing\Capabilities;
use App\Services\Publishing\PostPreview;
use App\Services\Publishing\PublisherRegistry;
use App\Services\Publishing\TextRequirements;
use App\Services\Publishing\TextRule;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Override;

/** Publicaciones de la marca actual. */
final class PostResource extends Resource
{
    #[Override]
    protected static ?string $model = Post::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    #[Override]
    protected static ?string $navigationLabel = 'Publicaciones';

    #[Override]
    protected static ?string $modelLabel = 'publicación';

    #[Override]
    protected static ?string $slug = 'publicaciones';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->disabled(static fn (?Post $record): bool => $record instanceof Post && Gate::denies('update', $record))->components([
            Select::make('social_account_id')
                ->label('Cuenta')
                ->options(static fn (): array => self::accountOptions())
                ->helperText('Puedes dejarla vacía mientras es un borrador.')
                ->live()
                ->searchable(),
            Select::make('campaign_id')
                ->label('Campaña')
                ->options(static fn (): array => self::brand()->campaigns()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Sin campaña')
                ->searchable(),
            Select::make('type')
                ->label('Tipo')
                ->options(static fn (Get $get): array => self::typeOptions($get))
                ->default(PostType::Feed->value)
                ->required()
                ->live(),
            Select::make('hashtag_group')
                ->label('Agregar un grupo de hashtags al texto')
                ->options(static fn (): array => self::brand()->hashtagGroups()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Elige un grupo')
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(static function (Set $set, Get $get, mixed $state): void {
                    $group = is_numeric($state) ? self::brand()->hashtagGroups()->find((int) $state) : null;

                    if ($group instanceof HashtagGroup) {
                        $caption = mb_rtrim(is_string($get('caption')) ? $get('caption') : '');
                        $set('caption', ($caption === '' ? '' : $caption."\n\n").$group->asText());
                    }

                    $set('hashtag_group', null);
                })
                ->columnSpanFull(),
            Textarea::make('caption')
                ->label('Texto')
                ->rows(6)
                ->live(debounce: 500)
                ->visible(static fn (Get $get): bool => self::textRule($get)->allowed ?? true)
                ->hint(static fn (Get $get): ?string => self::textHint($get))
                ->hintColor(static fn (Get $get): string => self::textRule($get)?->issues(self::string($get('caption')), '') === [] ? 'gray' : 'danger')
                ->columnSpanFull(),
            Section::make('Vista previa')
                ->description('Aproximada: cada red ajusta su diseño.')
                ->schema([
                    View::make('filament.posts.preview')
                        ->viewData(static fn (Get $get): array => ['preview' => self::preview($get)]),
                ])
                ->collapsible()
                ->columnSpanFull(),
            DateTimePicker::make('scheduled_at')
                ->label('Fecha y hora de publicación')
                ->timezone(static fn (): string => self::brand()->timezone)
                ->seconds(false),
            Repeater::make('media')
                ->label('Archivos')
                ->helperText('De la biblioteca de la marca, en el orden en que se publican.')
                ->schema([
                    Select::make('asset')
                        ->label('Archivo')
                        ->options(static fn (): array => self::mediaOptions())
                        ->searchable()
                        ->required()
                        ->distinct(),
                ])
                ->defaultItems(0)
                ->reorderable()
                ->addActionLabel('Agregar archivo')
                ->maxItems(10)
                ->columnSpanFull(),
        ])->columns(2);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['socialAccount', 'campaign']))
            ->columns([
                TextColumn::make('caption')->label('Texto')->limit(60)->searchable()->placeholder('Sin texto'),
                TextColumn::make('socialAccount.name')->label('Cuenta')->placeholder('Sin cuenta'),
                TextColumn::make('campaign.name')->label('Campaña')->placeholder('—'),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->formatStateUsing(static fn (PostType $state): string => $state->label()),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (PostStatus $state): string => $state->label()),
                TextColumn::make('scheduled_at')
                    ->label('Programada')
                    ->dateTime('d M Y H:i', self::brand()->timezone)
                    ->sortable()
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('campaign_id')
                    ->label('Campaña')
                    ->options(static fn (): array => self::brand()->campaigns()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(collect(PostStatus::cases())->mapWithKeys(static fn (PostStatus $status): array => [$status->value => $status->label()])),
            ])
            ->recordActions([EditAction::make()]);
    }

    /** La política pregunta por la marca de cada publicación: se carga junto con ella. */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('brand');
    }

    /**
     * Quien puede ver la publicación entra a su página aunque ya no sea un borrador:
     * ahí están los botones de estado, pero el formulario queda en solo lectura.
     */
    #[Override]
    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return self::getAuthorizationResponse('view', $record);
    }

    #[Override]
    public static function getRelations(): array
    {
        return [StatusChangesRelationManager::class, AttemptsRelationManager::class];
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }

    private static function preview(Get $get): ?PostPreview
    {
        $account = self::account($get);

        if (! $account instanceof SocialAccount) {
            return null;
        }

        /** @var array<array{asset?: int|string|null}> $items */
        $items = is_array($get('media')) ? $get('media') : [];
        $ids = array_values(array_filter(array_map(static fn (array $item): int => (int) ($item['asset'] ?? 0), $items)));
        $assets = self::brand()->mediaAssets()->whereIn('id', $ids)->get()->keyBy('id');

        return PostPreview::make(
            $account->network,
            $account->name,
            $account->username,
            PostType::tryFrom(self::string($get('type'))) ?? PostType::Feed,
            self::string($get('caption')),
            array_values(array_filter(array_map(static fn (int $id): ?MediaAsset => $assets->get($id), $ids))),
        );
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function account(Get $get): ?SocialAccount
    {
        $id = $get('social_account_id');

        return is_numeric($id) ? self::brand()->socialAccounts()->find((int) $id) : null;
    }

    /** Límites de texto de la cuenta y el tipo elegidos; sin cuenta no hay límites que mostrar. */
    private static function textRule(Get $get): ?TextRule
    {
        $account = self::account($get);
        $type = PostType::tryFrom(self::string($get('type')));

        return $account instanceof SocialAccount && $type instanceof PostType
            ? resolve(TextRequirements::class)->for($account->network, $type)
            : null;
    }

    private static function textHint(Get $get): ?string
    {
        $rule = self::textRule($get);

        if (! $rule instanceof TextRule || ! $rule->allowed) {
            return null;
        }

        $text = self::string($get('caption'));
        $parts = [];

        if ($rule->maxCharacters !== null) {
            $parts[] = sprintf('%s / %s caracteres', number_format(mb_strlen($text), 0, ',', '.'), number_format($rule->maxCharacters, 0, ',', '.'));
        }

        if ($rule->maxHashtags !== null) {
            $parts[] = sprintf('%d / %d hashtags', TextRule::countHashtags($text), $rule->maxHashtags);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Con cuenta, solo los tipos que su red publica (sola o en modo asistido).
     *
     * @return array<string, string>
     */
    private static function typeOptions(Get $get): array
    {
        $account = self::account($get);
        $capabilities = $account instanceof SocialAccount
            ? resolve(PublisherRegistry::class)->for($account->network)->capabilities()
            : null;

        return collect(PostType::cases())
            ->filter(static fn (PostType $type): bool => ! $capabilities instanceof Capabilities || $capabilities->modeFor($type) !== PublishMode::Unsupported)
            ->mapWithKeys(static fn (PostType $type): array => [$type->value => $type->label()])
            ->all();
    }

    private static function brand(): Brand
    {
        $brand = Filament::getTenant();
        throw_unless($brand instanceof Brand, LogicException::class);

        return $brand;
    }

    /**
     * @return array<int, string>
     */
    private static function accountOptions(): array
    {
        return self::brand()->socialAccounts()->get()
            ->mapWithKeys(static fn (SocialAccount $account): array => [$account->id => sprintf('%s (%s)', $account->name, $account->network->label())])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function mediaOptions(): array
    {
        return self::brand()->mediaAssets()
            ->where('status', MediaStatus::Ready)
            ->latest()
            ->get()
            ->mapWithKeys(static fn (MediaAsset $asset): array => [$asset->id => $asset->original_name])
            ->all();
    }
}
