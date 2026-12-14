<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Posts\ReschedulePost;
use App\Enums\CalendarMode;
use App\Exceptions\CannotReschedulePost;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Brand;
use App\Models\Post;
use App\Services\Calendar\CalendarRange;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Override;

/** Calendario mensual y semanal de las publicaciones de la marca. */
final class Calendar extends Page
{
    /** Publicaciones sin fecha que se ofrecen para arrastrar al calendario. */
    private const int UNSCHEDULED_LIMIT = 30;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    #[Override]
    protected static ?string $navigationLabel = 'Calendario';

    #[Override]
    protected static ?string $title = 'Calendario';

    #[Override]
    protected static ?string $slug = 'calendario';

    #[Override]
    protected static ?int $navigationSort = -1;

    #[Override]
    protected string $view = 'filament.pages.calendar';

    public string $mode = 'month';

    /** Día de referencia, Y-m-d en la zona de la marca. */
    public string $anchor = '';

    public ?int $campaign = null;

    public ?int $account = null;

    public function mount(): void
    {
        $this->anchor = CarbonImmutable::now(self::brand()->timezone)->format('Y-m-d');
    }

    public function setMode(string $mode): void
    {
        $this->mode = CalendarMode::tryFrom($mode)->value ?? CalendarMode::Month->value;
    }

    public function previous(): void
    {
        $this->anchor = $this->range()->previous()->format('Y-m-d');
    }

    public function next(): void
    {
        $this->anchor = $this->range()->next()->format('Y-m-d');
    }

    public function today(): void
    {
        $this->mount();
    }

    /** Se llama al soltar una publicación sobre un día. */
    public function movePost(int $postId, string $day): void
    {
        $brand = self::brand();
        $post = $brand->posts()->find($postId);

        if (! $post instanceof Post) {
            return;
        }

        $post->setRelation('brand', $brand);
        abort_unless(Gate::allows('reschedule', $post), 403);

        try {
            resolve(ReschedulePost::class)->handle($post, CarbonImmutable::parse($day, $brand->timezone));
        } catch (CannotReschedulePost $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title('Publicación movida al '.$post->scheduled_at?->setTimezone($brand->timezone)->translatedFormat('j \d\e F, H:i').'.')->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    protected function getViewData(): array
    {
        $brand = self::brand();
        $range = $this->range();
        [$from, $to] = $range->utcBounds();

        $posts = $this->query($brand)
            ->where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<', $to)
            ->orderBy('scheduled_at')
            ->get();
        $this->withBrand($posts, $brand);

        $unscheduled = $this->query($brand)
            ->whereNull('scheduled_at')
            ->latest()
            ->limit(self::UNSCHEDULED_LIMIT)
            ->get();
        $this->withBrand($unscheduled, $brand);

        return [
            'range' => $range,
            'timezone' => $brand->timezone,
            'today' => CarbonImmutable::now($brand->timezone)->format('Y-m-d'),
            'postsByDay' => $posts->groupBy(static fn (Post $post): string => $post->scheduled_at?->setTimezone($brand->timezone)->format('Y-m-d') ?? ''),
            'unscheduled' => $unscheduled,
            'movable' => $posts->merge($unscheduled)->filter(static fn (Post $post): bool => Gate::allows('reschedule', $post))->pluck('id')->all(),
            'campaigns' => $brand->campaigns()->orderBy('name')->pluck('name', 'id'),
            'accounts' => $brand->socialAccounts()->orderBy('name')->pluck('name', 'id'),
            'editUrl' => static fn (Post $post): string => PostResource::getUrl('edit', ['record' => $post]),
        ];
    }

    private function range(): CalendarRange
    {
        return CalendarRange::make(
            CalendarMode::tryFrom($this->mode) ?? CalendarMode::Month,
            CarbonImmutable::parse($this->anchor, self::brand()->timezone),
        );
    }

    /**
     * @return Builder<Post>
     */
    private function query(Brand $brand): Builder
    {
        return Post::query()
            ->where('brand_id', $brand->id)
            ->with(['socialAccount', 'campaign'])
            ->when($this->campaign, static fn (Builder $query, int $id): Builder => $query->where('campaign_id', $id))
            ->when($this->account, static fn (Builder $query, int $id): Builder => $query->where('social_account_id', $id));
    }

    /**
     * La política pregunta por la marca de cada publicación: se les da la ya cargada.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, Post>
     */
    private function withBrand(Collection $posts, Brand $brand): Collection
    {
        return $posts->each(static fn (Post $post) => $post->setRelation('brand', $brand));
    }

    private static function brand(): Brand
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand ? $brand : throw new LogicException('El calendario solo se abre dentro de una marca.');
    }
}
