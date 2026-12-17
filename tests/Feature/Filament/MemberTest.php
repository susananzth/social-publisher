<?php

declare(strict_types=1);

use App\Actions\Members\InviteMember;
use App\Enums\BrandRole;
use App\Filament\Resources\Members\Pages\ManageMembers;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\MemberInvited;
use App\Policies\MembershipPolicy;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;

use function Pest\Livewire\livewire;

it('el administrador agrega a una persona con cuenta y le avisa', function (): void {
    Notification::fake();
    [, $brand] = editorMember(BrandRole::Admin);
    $other = User::factory()->create();

    livewire(ManageMembers::class)
        ->callAction('invite', ['email' => $other->email, 'role' => 'client'])
        ->assertHasNoActionErrors();

    expect($other->roleIn($brand))->toBe(BrandRole::Client);
    Notification::assertSentTo($other, MemberInvited::class, fn (MemberInvited $n): bool => ! $n->newAccount);
});

it('crea la cuenta de quien no existe y manda el enlace para elegir clave', function (): void {
    Notification::fake();
    [, $brand] = editorMember(BrandRole::Admin);

    livewire(ManageMembers::class)
        ->callAction('invite', ['email' => 'Nueva@Example.com', 'name' => 'Nueva', 'role' => 'editor']);

    $user = User::query()->where('email', 'nueva@example.com')->sole();
    expect($user->roleIn($brand))->toBe(BrandRole::Editor);
    Notification::assertSentTo($user, MemberInvited::class, fn (MemberInvited $n): bool => $n->newAccount && str_contains($n->url, 'reset'));
});

it('no repite miembros ni crea cuentas sin nombre', function (): void {
    Notification::fake();
    [$user] = editorMember(BrandRole::Admin);

    livewire(ManageMembers::class)->callAction('invite', ['email' => $user->email, 'role' => 'editor']);
    livewire(ManageMembers::class)->callAction('invite', ['email' => 'sin@example.com', 'role' => 'editor']);

    expect(Membership::query()->count())->toBe(1)
        ->and(User::query()->where('email', 'sin@example.com')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('cambia el rol, quita miembros y protege a la última administradora', function (): void {
    [$admin, $brand] = editorMember(BrandRole::Admin);
    $other = User::factory()->create();
    $brand->members()->attach($other, ['role' => BrandRole::Editor]);
    $mine = Membership::query()->where('user_id', $admin->id)->sole();
    $theirs = Membership::query()->where('user_id', $other->id)->sole();

    livewire(ManageMembers::class)
        ->callAction(TestAction::make('edit')->table($theirs), ['role' => 'client'])
        ->assertHasNoActionErrors();
    livewire(ManageMembers::class)
        ->callAction(TestAction::make('edit')->table($mine), ['role' => 'editor'])
        ->assertHasActionErrors(['role']);
    livewire(ManageMembers::class)
        ->assertActionHidden(TestAction::make('delete')->table($mine))
        ->callAction(TestAction::make('delete')->table($theirs));

    expect(Membership::query()->count())->toBe(1)
        ->and($admin->roleIn($brand))->toBe(BrandRole::Admin);
});

it('editor y cliente ven el equipo pero no lo cambian', function (BrandRole $role): void {
    editorMember($role);

    livewire(ManageMembers::class)->assertSuccessful()->assertActionHidden('invite');
})->with([BrandRole::Editor, BrandRole::Client]);

it('la acción crea la cuenta con nombre y una clave aleatoria, y usa el enlace que le pasan', function (): void {
    Notification::fake();
    [, $brand] = editorMember(BrandRole::Admin);

    $membership = resolve(InviteMember::class)->handle($brand, '  Ana@Example.com ', BrandRole::Client, ' Ana ', fn (User $user, ?string $token): string => 'https://x.test/'.$token);

    $user = User::query()->where('email', 'ana@example.com')->sole();
    expect($user->name)->toBe('Ana')
        ->and($user->password)->not->toBe('')
        ->and($membership->brand_id)->toBe($brand->id)
        ->and($membership->user_id)->toBe($user->id)
        ->and($membership->role)->toBe(BrandRole::Client);
    Notification::assertSentTo($user, MemberInvited::class, fn (MemberInvited $n): bool => str_starts_with($n->url, 'https://x.test/') && mb_strlen($n->url) > 20 && $n->roleLabel === 'Cliente aprobador');
});

it('a quien ya tiene cuenta le llega el enlace sin token', function (): void {
    Notification::fake();
    [, $brand] = editorMember(BrandRole::Admin);
    $other = User::factory()->create();

    resolve(InviteMember::class)->handle($brand, $other->email, BrandRole::Editor, null, fn (User $user, ?string $token): string => $token === null ? 'brand-url' : 'reset-url');

    Notification::assertSentTo($other, MemberInvited::class, fn (MemberInvited $n): bool => $n->url === 'brand-url');
});

it('la política del equipo niega cuando no hay marca abierta', function (): void {
    [$user] = editorMember(BrandRole::Admin);
    Filament::setTenant(null);

    expect((new MembershipPolicy)->viewAny($user))->toBeFalse()
        ->and((new MembershipPolicy)->create($user))->toBeFalse();
});
