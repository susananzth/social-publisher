<?php

declare(strict_types=1);

use App\Actions\Posts\ReschedulePost;
use App\Enums\BrandRole;
use App\Enums\CalendarMode;
use App\Enums\PostStatus;
use App\Exceptions\CannotReschedulePost;
use App\Filament\Pages\Calendar;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\Post;
use App\Services\Calendar\CalendarRange;
use Carbon\CarbonImmutable;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
});

it('el mes se completa con las semanas vecinas, de lunes a domingo', function (): void {
    $range = CalendarRange::make(CalendarMode::Month, CarbonImmutable::parse('2027-03-10', 'America/Lima'));
    $days = $range->days();

    expect($days)->toHaveCount(35)
        ->and($days[0]->format('Y-m-d'))->toBe('2027-03-01')
        ->and($days[34]->format('Y-m-d'))->toBe('2027-04-04')
        ->and($range->title())->toBe('Marzo 2027')
        ->and($range->next()->format('Y-m-d'))->toBe('2027-04-10')
        ->and($range->previous()->format('Y-m-d'))->toBe('2027-02-10');
});

it('la semana va de lunes a domingo y avanza de a siete días', function (): void {
    $range = CalendarRange::make(CalendarMode::Week, CarbonImmutable::parse('2027-03-10', 'America/Lima'));

    expect($range->days())->toHaveCount(7)
        ->and($range->start->format('Y-m-d'))->toBe('2027-03-08')
        ->and($range->end->format('Y-m-d'))->toBe('2027-03-14')
        ->and($range->next()->format('Y-m-d'))->toBe('2027-03-17')
        ->and($range->title())->toContain('8 mar');
});

it('mueve la publicación de día y conserva la hora de la marca', function (): void {
    $brand = Brand::factory()->create(['timezone' => 'America/Lima']);
    // 20:30 en Lima = 01:30 UTC del día siguiente.
    $post = Post::factory()->create(['brand_id' => $brand->id, 'status' => PostStatus::Scheduled, 'scheduled_at' => '2027-03-20 01:30:00']);

    resolve(ReschedulePost::class)->handle($post->load('brand'), CarbonImmutable::parse('2027-03-25', 'America/Lima'));

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-26 01:30');
});

it('sin fecha previa queda a las 09:00 de la marca', function (): void {
    $brand = Brand::factory()->create(['timezone' => 'America/Lima']);
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    resolve(ReschedulePost::class)->handle($post->load('brand'), CarbonImmutable::parse('2027-03-25', 'America/Lima'));

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-25 14:00');
});

it('no mueve al pasado ni lo que ya se publica', function (): void {
    $post = Post::factory()->create(['scheduled_at' => '2027-03-20 15:00:00'])->load('brand');
    $published = Post::factory()->inStatus(PostStatus::Published)->create()->load('brand');
    $action = resolve(ReschedulePost::class);

    expect(fn () => $action->handle($post, CarbonImmutable::parse('2027-03-01', $post->brand->timezone)))
        ->toThrow(CannotReschedulePost::class, 'ya pasó')
        ->and(fn () => $action->handle($published, CarbonImmutable::parse('2027-04-01')))
        ->toThrow(CannotReschedulePost::class, 'publicada');
});

it('el calendario muestra las publicaciones de la marca en su día', function (): void {
    $foreign = Post::factory()->create(['caption' => 'De otra marca', 'scheduled_at' => '2027-03-12 15:00:00']);
    [, $brand] = editorMember();
    $campaign = Campaign::factory()->create(['brand_id' => $brand->id, 'name' => 'Verano']);
    Post::factory()->create(['brand_id' => $brand->id, 'caption' => 'Texto del lunes', 'campaign_id' => $campaign->id, 'scheduled_at' => '2027-03-15 15:00:00']);
    Post::factory()->create(['brand_id' => $brand->id, 'caption' => 'Sin campaña ni fecha']);
    Post::factory()->create(['brand_id' => $brand->id, 'caption' => 'Fuera del mes', 'scheduled_at' => '2027-06-15 15:00:00']);

    livewire(Calendar::class)
        ->assertSee('Marzo 2027')
        ->assertSee('Texto del lunes')
        ->assertSee('Sin campaña ni fecha')
        ->assertDontSee('Fuera del mes')
        ->assertDontSee('De otra marca')
        ->set('campaign', $campaign->id)
        ->assertSee('Texto del lunes')
        ->assertDontSee('Sin campaña ni fecha')
        ->call('next')
        ->assertSee('Abril 2027')
        ->call('today')
        ->call('setMode', 'week')
        ->assertSee('8 mar')
        ->call('previous')
        ->assertSee('1 mar');

    expect($foreign->brand_id)->not->toBe($brand->id);
});

it('arrastrar una publicación a otro día la reprograma', function (): void {
    [, $brand] = editorMember();
    $post = Post::factory()->create(['brand_id' => $brand->id, 'status' => PostStatus::Approved, 'scheduled_at' => '2027-03-15 15:00:00']);

    livewire(Calendar::class)
        ->call('movePost', $post->id, '2027-03-18')
        ->assertNotified();

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-18 15:00');
});

it('al soltar en el pasado avisa y no cambia nada', function (): void {
    [, $brand] = editorMember();
    $post = Post::factory()->create(['brand_id' => $brand->id, 'scheduled_at' => '2027-03-15 15:00:00']);

    livewire(Calendar::class)
        ->call('movePost', $post->id, '2027-03-01')
        ->assertNotified('Esa hora ya pasó: elige un día y hora que no hayan pasado.');

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-15 15:00');
});

it('el cliente ve el calendario pero no mueve publicaciones', function (): void {
    [, $brand] = editorMember(BrandRole::Client);
    $post = Post::factory()->create(['brand_id' => $brand->id, 'scheduled_at' => '2027-03-15 15:00:00']);

    livewire(Calendar::class)
        ->assertSuccessful()
        ->assertSee('Marzo 2027')
        ->call('movePost', $post->id, '2027-03-18')
        ->assertForbidden();

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d'))->toBe('2027-03-15');
});

it('no mueve publicaciones de otra marca', function (): void {
    $foreign = Post::factory()->create(['scheduled_at' => '2027-03-15 15:00:00']);
    editorMember(BrandRole::Admin);

    livewire(Calendar::class)
        ->call('movePost', $foreign->id, '2027-03-18')
        ->assertSuccessful();

    expect($foreign->refresh()->scheduled_at?->utc()->format('Y-m-d'))->toBe('2027-03-15');
});

it('con hora cambia día y hora y conserva los minutos', function (): void {
    $brand = Brand::factory()->create(['timezone' => 'America/Lima']);
    // 20:30 en Lima.
    $post = Post::factory()->create(['brand_id' => $brand->id, 'status' => PostStatus::Scheduled, 'scheduled_at' => '2027-03-20 01:30:00']);

    resolve(ReschedulePost::class)->handle($post->load('brand'), CarbonImmutable::parse('2027-03-25', 'America/Lima'), 11);

    // 11:30 en Lima = 16:30 UTC.
    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-25 16:30');
});

it('sin fecha previa y con hora queda en punto', function (): void {
    $brand = Brand::factory()->create(['timezone' => 'America/Lima']);
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    resolve(ReschedulePost::class)->handle($post->load('brand'), CarbonImmutable::parse('2027-03-25', 'America/Lima'), 0);

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-25 05:00');
});

it('rechaza horas que no existen', function (int $hour): void {
    $brand = Brand::factory()->create();
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    expect(fn () => resolve(ReschedulePost::class)->handle($post->load('brand'), CarbonImmutable::parse('2027-03-25'), $hour))
        ->toThrow(CannotReschedulePost::class, 'Esa hora no existe: elige una entre las 00 y las 23.');
})->with([-1, 24]);

it('acepta la última hora del día', function (): void {
    $brand = Brand::factory()->create(['timezone' => 'UTC']);
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    resolve(ReschedulePost::class)->handle($post->load('brand'), CarbonImmutable::parse('2027-03-25', 'UTC'), 23);

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-25 23:00');
});

it('la semana muestra la grilla por horas con cada publicación en su hora', function (): void {
    [, $brand] = editorMember();
    $brand->update(['timezone' => 'UTC']);
    Post::factory()->create(['brand_id' => $brand->id, 'scheduled_at' => '2027-03-11 14:15:00', 'caption' => 'Martes por la tarde']);

    livewire(Calendar::class)
        ->call('setMode', 'week')
        ->assertSee('23:00')
        ->assertSee('Martes por la tarde')
        ->assertViewHas('postsBySlot', fn ($slots): bool => $slots->keys()->all() === ['2027-03-11 14']);
});

it('soltar en una hora de la semana reprograma día y hora', function (): void {
    [, $brand] = editorMember();
    $brand->update(['timezone' => 'UTC']);
    $post = Post::factory()->create(['brand_id' => $brand->id, 'status' => PostStatus::Approved, 'scheduled_at' => '2027-03-15 15:45:00']);

    livewire(Calendar::class)
        ->call('setMode', 'week')
        ->call('movePost', $post->id, '2027-03-17', 8)
        ->assertNotified();

    expect($post->refresh()->scheduled_at?->utc()->format('Y-m-d H:i'))->toBe('2027-03-17 08:45');
});
