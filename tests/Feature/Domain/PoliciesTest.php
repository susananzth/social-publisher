<?php

declare(strict_types=1);

use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Models\Brand;
use App\Models\Membership;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Policies\MembershipPolicy;
use Filament\Facades\Filament;

function memberOf(Brand $brand, ?BrandRole $role): User
{
    $user = User::factory()->create();

    if ($role instanceof BrandRole) {
        $brand->members()->attach($user, ['role' => $role]);
    }

    return $user;
}

describe('marcas', function (): void {
    it('en agencia solo la administración de la plataforma crea marcas', function (): void {
        config(['social.edition' => 'agency', 'social.admin_emails' => ['admin@example.com']]);

        expect(User::factory()->create(['email' => 'admin@example.com'])->can('create', Brand::class))->toBeTrue()
            ->and(User::factory()->create()->can('create', Brand::class))->toBeFalse();
    });

    it('en personal se crea una sola marca', function (): void {
        config(['social.edition' => 'personal']);
        $user = User::factory()->create();

        expect($user->can('create', Brand::class))->toBeTrue();

        Brand::factory()->create();

        expect($user->can('create', Brand::class))->toBeFalse();
    });

    it('solo quien administra edita la marca', function (?BrandRole $role, bool $view, bool $update): void {
        $brand = Brand::factory()->create();
        $user = memberOf($brand, $role);

        expect($user->can('view', $brand))->toBe($view)
            ->and($user->can('update', $brand))->toBe($update);
    })->with([
        'admin' => [BrandRole::Admin, true, true],
        'editor' => [BrandRole::Editor, true, false],
        'cliente' => [BrandRole::Client, true, false],
        'ajeno' => [null, false, false],
    ]);

    it('borrar marcas solo en agencia y solo quien administra', function (string $edition, ?BrandRole $role, bool $expected): void {
        config(['social.edition' => $edition]);
        $brand = Brand::factory()->create();

        expect(memberOf($brand, $role)->can('delete', $brand))->toBe($expected);
    })->with([
        ['agency', BrandRole::Admin, true],
        ['agency', BrandRole::Editor, false],
        ['personal', BrandRole::Admin, false],
    ]);
});

describe('cuentas sociales', function (): void {
    it('solo quien administra conecta y gestiona cuentas', function (?BrandRole $role, bool $view, bool $manage): void {
        $account = SocialAccount::factory()->create();
        $user = memberOf($account->brand, $role);
        Filament::setTenant($account->brand, isQuiet: true);

        expect($user->can('viewAny', SocialAccount::class))->toBeTrue()
            ->and($user->can('view', $account))->toBe($view)
            ->and($user->can('create', SocialAccount::class))->toBe($manage)
            ->and($user->can('update', $account))->toBe($manage)
            ->and($user->can('delete', $account))->toBe($manage);
    })->with([
        'admin' => [BrandRole::Admin, true, true],
        'editor' => [BrandRole::Editor, true, false],
        'cliente' => [BrandRole::Client, true, false],
        'ajeno' => [null, false, false],
    ]);

    it('sin marca actual no se crean cuentas', function (): void {
        expect(User::factory()->create()->can('create', SocialAccount::class))->toBeFalse();
    });
});

describe('publicaciones', function (): void {
    it('admin y editor crean y editan borradores; el cliente no', function (?BrandRole $role, bool $view, bool $edit): void {
        $post = Post::factory()->create();
        $user = memberOf($post->brand, $role);
        Filament::setTenant($post->brand, isQuiet: true);

        expect($user->can('viewAny', Post::class))->toBeTrue()
            ->and($user->can('view', $post))->toBe($view)
            ->and($user->can('create', Post::class))->toBe($edit)
            ->and($user->can('update', $post))->toBe($edit)
            ->and($user->can('delete', $post))->toBe($edit);
    })->with([
        'admin' => [BrandRole::Admin, true, true],
        'editor' => [BrandRole::Editor, true, true],
        'cliente' => [BrandRole::Client, true, false],
        'ajeno' => [null, false, false],
    ]);

    it('sin marca actual no se crean publicaciones', function (): void {
        expect(User::factory()->create()->can('create', Post::class))->toBeFalse();
    });

    it('lo que no es borrador no se edita', function (): void {
        $post = Post::factory()->inStatus(PostStatus::Approved)->create();

        expect(memberOf($post->brand, BrandRole::Admin)->can('update', $post))->toBeFalse();
    });

    it('lo publicado o en curso no se borra', function (PostStatus $status, bool $expected): void {
        $post = Post::factory()->forAccount()->inStatus($status)->create();

        expect(memberOf($post->brand, BrandRole::Admin)->can('delete', $post))->toBe($expected);
    })->with([
        [PostStatus::Publishing, false],
        [PostStatus::Published, false],
        [PostStatus::Failed, true],
        [PostStatus::Scheduled, true],
    ]);

    it('decide quién mueve cada estado', function (PostStatus $from, PostStatus $to, array $allowed): void {
        $post = Post::factory()->forAccount()->inStatus($from)->create();

        foreach ([BrandRole::Admin, BrandRole::Editor, BrandRole::Client] as $role) {
            $user = memberOf($post->brand, $role);

            expect($user->can('transition', [$post, $to]))
                ->toBe(in_array($role, $allowed, true), "{$role->value}: {$from->value} → {$to->value}");
        }

        expect(memberOf($post->brand, null)->can('transition', [$post, $to]))->toBeFalse();
    })->with([
        'enviar a revisión' => [PostStatus::Draft, PostStatus::InReview, [BrandRole::Admin, BrandRole::Editor]],
        'aprobar sin revisión' => [PostStatus::Draft, PostStatus::Approved, [BrandRole::Admin]],
        'aprobar en revisión' => [PostStatus::InReview, PostStatus::Approved, [BrandRole::Admin, BrandRole::Client]],
        'pedir cambios' => [PostStatus::InReview, PostStatus::Draft, [BrandRole::Admin, BrandRole::Editor, BrandRole::Client]],
        'devolver aprobada' => [PostStatus::Approved, PostStatus::Draft, [BrandRole::Admin, BrandRole::Editor]],
        'programar' => [PostStatus::Approved, PostStatus::Scheduled, [BrandRole::Admin, BrandRole::Editor]],
        'reprogramar fallida' => [PostStatus::Failed, PostStatus::Scheduled, [BrandRole::Admin, BrandRole::Editor]],
        'marcar publicada a mano' => [PostStatus::ManualActionRequired, PostStatus::Published, [BrandRole::Admin, BrandRole::Editor]],
        'publicar en directo' => [PostStatus::Scheduled, PostStatus::Published, []],
        'tomar para publicar' => [PostStatus::Scheduled, PostStatus::Publishing, []],
        'marcar fallida' => [PostStatus::Publishing, PostStatus::Failed, []],
    ]);
});

it('la política del equipo exige ser miembro y solo el administrador cambia', function (): void {
    [$editor, $brand] = editorMember();
    $admin = User::factory()->create();
    $outsider = User::factory()->create();
    $brand->members()->attach($admin, ['role' => BrandRole::Admin]);
    $mine = Membership::query()->where('user_id', $editor->id)->sole();
    $policy = new MembershipPolicy;

    expect($policy->viewAny($editor))->toBeTrue()
        ->and($policy->viewAny($outsider))->toBeFalse()
        ->and($policy->create($admin))->toBeTrue()
        ->and($policy->create($editor))->toBeFalse()
        ->and($policy->create($outsider))->toBeFalse()
        ->and($policy->view($editor, $mine))->toBeTrue()
        ->and($policy->view($outsider, $mine))->toBeFalse()
        ->and($policy->update($admin, $mine))->toBeTrue()
        ->and($policy->update($editor, $mine))->toBeFalse()
        ->and($policy->delete($admin, $mine))->toBeTrue()
        ->and($policy->delete($editor, $mine))->toBeFalse();
});
