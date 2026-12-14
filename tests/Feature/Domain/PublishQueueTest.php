<?php

declare(strict_types=1);

use App\Actions\Posts\PublishPost;
use App\Enums\BrandRole;
use App\Enums\Network;
use App\Enums\PostStatus;
use App\Enums\PublishOutcome;
use App\Jobs\PublishPostJob;
use App\Models\Post;
use App\Models\User;
use App\Notifications\PostNeedsAttention;
use App\Services\Publishing\Connectors\FakePublisher;
use App\Services\Publishing\PublisherRegistry;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

function fakeNetwork(): FakePublisher
{
    $fake = new FakePublisher(Network::Instagram);
    app()->instance(PublisherRegistry::class, new PublisherRegistry([$fake]));

    return $fake;
}

it('registra cada intento con su resultado', function (): void {
    fakeNetwork();
    $post = Post::factory()->due()->create();

    resolve(PublishPost::class)->handle($post);

    $attempt = $post->publishAttempts()->sole();

    expect($post->refresh()->attempts)->toBe(1)
        ->and($attempt->number)->toBe(1)
        ->and($attempt->outcome)->toBe(PublishOutcome::Published)
        ->and($attempt->finished_at->gte($attempt->started_at))->toBeTrue();
});

it('un fallo reintentable deja la publicación programada con espera y sin avisar', function (): void {
    Notification::fake();
    $fake = fakeNetwork();
    $fake->failNext('La red está caída.', retryable: true);
    $post = Post::factory()->due()->create();

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())
        ->status->toBe(PostStatus::Scheduled)
        ->last_error->toBe('La red está caída.')
        ->next_attempt_at->not->toBeNull()
        ->and($post->next_attempt_at?->isFuture())->toBeTrue();

    Notification::assertNothingSent();
});

it('no vuelve a tomar una publicación que espera su reintento', function (): void {
    Bus::fake();
    $waiting = Post::factory()->due()->create(['next_attempt_at' => now()->addMinutes(5)]);
    $ready = Post::factory()->due()->create(['next_attempt_at' => now()->subMinute()]);

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    Bus::assertDispatchedTimes(PublishPostJob::class, 1);
    Bus::assertDispatched(PublishPostJob::class, fn (PublishPostJob $job): bool => $job->post->is($ready) && ! $job->post->is($waiting));
});

it('al agotar los intentos queda fallida y avisa a quien la creó y a quien administra', function (): void {
    Notification::fake();
    $fake = fakeNetwork();
    $post = Post::factory()->due()->create(['attempts' => 2]);
    $author = User::factory()->create();
    $admin = User::factory()->create();
    $client = User::factory()->create();
    $post->brand->members()->attach($author, ['role' => BrandRole::Editor]);
    $post->brand->members()->attach($admin, ['role' => BrandRole::Admin]);
    $post->brand->members()->attach($client, ['role' => BrandRole::Client]);
    $post->forceFill(['created_by' => $author->id])->save();
    $fake->failNext('Límite de la red.', retryable: true);

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())->status->toBe(PostStatus::Failed)->attempts->toBe(3);
    Notification::assertSentTo([$author, $admin], PostNeedsAttention::class);
    Notification::assertNotSentTo($client, PostNeedsAttention::class);
});

it('un fallo definitivo no se reintenta y avisa', function (): void {
    Notification::fake();
    $fake = fakeNetwork();
    $fake->failNext('Contenido rechazado.');
    $post = Post::factory()->due()->create();
    $admin = User::factory()->create();
    $post->brand->members()->attach($admin, ['role' => BrandRole::Admin]);

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh()->status)->toBe(PostStatus::Failed);
    Notification::assertSentTo($admin, PostNeedsAttention::class);
});

it('la acción manual avisa', function (): void {
    Notification::fake();
    $fake = fakeNetwork();
    $fake->requireManualNext('Publícala desde el celular.');
    $post = Post::factory()->due()->create();
    $admin = User::factory()->create();
    $post->brand->members()->attach($admin, ['role' => BrandRole::Admin]);

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh()->status)->toBe(PostStatus::ManualActionRequired);
    Notification::assertSentTo($admin, PostNeedsAttention::class);
});

it('el correo dice qué pasó y enlaza a la publicación', function (): void {
    $post = Post::factory()->due()->create(['status' => PostStatus::Failed, 'last_error' => 'Contenido rechazado.']);

    $mail = new PostNeedsAttention($post)->toMail(User::factory()->create());

    expect($mail->subject)->toBe('Una publicación no se pudo publicar')
        ->and($mail->introLines)->toContain('Contenido rechazado.')
        ->and($mail->actionUrl)->toContain($post->brand->slug);
});

it('manda a la cola solo las vencidas, una vez cada una', function (): void {
    Bus::fake();
    Post::factory()->due()->count(2)->create();
    Post::factory()->forAccount()->create(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->addHour()]);
    Post::factory()->create();

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    Bus::assertDispatchedTimes(PublishPostJob::class, 2);
});

it('el trabajo usa la cola de publicación y publica', function (): void {
    fakeNetwork();
    $post = Post::factory()->due()->create();
    $job = new PublishPostJob($post);

    expect($job->connection)->toBe('redis-publish')
        ->and($job->queue)->toBe('publishing')
        ->and($job->uniqueId())->toBe((string) $post->id);

    dispatch_sync($job);

    expect($post->refresh()->status)->toBe(PostStatus::Published);
});

it('rescata las publicaciones que se quedaron publicando', function (): void {
    Notification::fake();
    $stuck = Post::factory()->due()->create(['status' => PostStatus::Publishing]);
    $fresh = Post::factory()->due()->create(['status' => PostStatus::Publishing]);
    Post::query()->whereKey($stuck->id)->toBase()->update(['updated_at' => now()->subMinutes(30)]);
    $admin = User::factory()->create();
    $stuck->brand->members()->attach($admin, ['role' => BrandRole::Admin]);

    $this->artisan('posts:recover-stuck')->assertSuccessful();

    expect($stuck->refresh()->status)->toBe(PostStatus::Failed)
        ->and($stuck->last_error)->toContain('interrumpió')
        ->and($fresh->refresh()->status)->toBe(PostStatus::Publishing);
    Notification::assertSentToTimes($admin, PostNeedsAttention::class, 1);
});
