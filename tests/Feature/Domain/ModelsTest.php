<?php

declare(strict_types=1);

use App\Actions\Brands\CreateBrand;
use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Models\Brand;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('crea la marca con slug único y deja a quien la crea como admin', function (): void {
    $owner = User::factory()->create();
    $action = resolve(CreateBrand::class);

    $first = $action->handle($owner, 'Café Ñandú', 'America/Lima');
    $second = $action->handle($owner, 'Café Ñandú', 'UTC');
    $third = $action->handle($owner, 'Café Ñandú', 'UTC');

    expect($first->slug)->toBe('cafe-nandu')
        ->and($second->slug)->toBe('cafe-nandu-2')
        ->and($third->slug)->toBe('cafe-nandu-3')
        ->and($first->timezone)->toBe('America/Lima')
        ->and($owner->roleIn($first))->toBe(BrandRole::Admin);
});

it('usa un slug genérico si el nombre no tiene letras', function (): void {
    expect(resolve(CreateBrand::class)->handle(User::factory()->create(), '¡¡¡', 'UTC')->slug)->toBe('marca');
});

it('el usuario ve solo sus marcas, ordenadas por nombre', function (): void {
    $user = User::factory()->create();
    $b = Brand::factory()->withMember($user, BrandRole::Editor)->create(['name' => 'Beta']);
    $a = Brand::factory()->withMember($user, BrandRole::Client)->create(['name' => 'Alfa']);
    $other = Brand::factory()->create();

    expect($user->getTenants(filament()->getPanel('app'))->pluck('id')->all())->toBe([$a->id, $b->id])
        ->and($user->canAccessTenant($a))->toBeTrue()
        ->and($user->canAccessTenant($other))->toBeFalse()
        ->and($user->canAccessTenant($user))->toBeFalse()
        ->and($user->roleIn($a))->toBe(BrandRole::Client)
        ->and($user->roleIn($other))->toBeNull()
        ->and($a->members()->first()?->membership->role)->toBe(BrandRole::Client);
});

it('guarda el token cifrado y no lo expone', function (): void {
    $account = SocialAccount::factory()->create(['access_token' => 'secreto-123']);

    $raw = DB::table('social_accounts')->where('id', $account->id)->value('access_token');

    expect($raw)->not->toContain('secreto-123')
        ->and($account->refresh()->access_token)->toBe('secreto-123')
        ->and($account->toArray())->not->toHaveKey('access_token');
});

it('cada publicación nace en borrador con su propia clave de idempotencia', function (): void {
    $a = Post::factory()->create();
    $b = Post::factory()->create();

    expect($a->status)->toBe(PostStatus::Draft)
        ->and($a->idempotency_key)->toBeUuid()
        ->and($a->idempotency_key)->not->toBe($b->idempotency_key)
        ->and(Post::factory()->create(['idempotency_key' => '0193b0f2-0000-7000-8000-000000000000'])->idempotency_key)
        ->toBe('0193b0f2-0000-7000-8000-000000000000');
});

it('relaciona marca, cuenta, autor y publicaciones', function (): void {
    $author = User::factory()->create();
    $post = Post::factory()->forAccount()->create(['created_by' => $author->id]);

    expect($post->author?->is($author))->toBeTrue()
        ->and($post->socialAccount?->brand->is($post->brand))->toBeTrue()
        ->and($post->brand->posts()->pluck('id')->all())->toBe([$post->id])
        ->and($post->brand->socialAccounts()->count())->toBe(1);
});

it('encuentra las programadas que ya vencieron', function (): void {
    $due = Post::factory()->due()->create();
    Post::factory()->forAccount()->inStatus(PostStatus::Scheduled)->create(['scheduled_at' => now()->addMinute()]);
    Post::factory()->forAccount()->inStatus(PostStatus::Approved)->create(['scheduled_at' => now()->subHour()]);
    $exact = Post::factory()->forAccount()->inStatus(PostStatus::Scheduled)->create(['scheduled_at' => now()]);

    expect(Post::query()->due(now())->orderBy('id')->pluck('id')->all())->toBe([$due->id, $exact->id]);
});
