<?php

declare(strict_types=1);

use App\Enums\BrandRole;
use App\Filament\Pages\Tenancy\EditBrandProfile;
use App\Filament\Pages\Tenancy\RegisterBrand;
use App\Models\Brand;
use App\Models\User;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

it('lleva al panel de su marca a quien tiene una', function (): void {
    $user = User::factory()->create();
    $brand = Brand::factory()->withMember($user, BrandRole::Editor)->create();

    $this->actingAs($user)->get('/')->assertRedirect("/{$brand->slug}");
    $this->actingAs($user)->get("/{$brand->slug}")->assertOk();
});

it('no deja entrar a una marca ajena', function (): void {
    $user = User::factory()->create();
    Brand::factory()->withMember($user)->create();
    $other = Brand::factory()->create();

    $this->actingAs($user)->get("/{$other->slug}")->assertNotFound();
});

it('la administración de la plataforma registra una marca y queda como admin', function (): void {
    config(['social.edition' => 'agency', 'social.admin_emails' => ['admin@example.com']]);
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $this->actingAs($admin);

    livewire(RegisterBrand::class)
        ->fillForm(['name' => 'Panadería Sol', 'timezone' => 'America/Lima'])
        ->call('register')
        ->assertHasNoFormErrors()
        ->assertRedirect('/panaderia-sol');

    $brand = Brand::query()->where('slug', 'panaderia-sol')->sole();

    expect($brand->timezone)->toBe('America/Lima')
        ->and($admin->roleIn($brand))->toBe(BrandRole::Admin)
        ->and(RegisterBrand::getLabel())->toBe('Crear marca');
});

it('valida la zona horaria al registrar', function (): void {
    config(['social.edition' => 'personal']);
    $this->actingAs(User::factory()->create());

    livewire(RegisterBrand::class)
        ->fillForm(['name' => 'Marca', 'timezone' => 'Marte/Olympus'])
        ->call('register')
        ->assertHasFormErrors(['timezone']);
});

it('en personal no se registra una segunda marca', function (): void {
    config(['social.edition' => 'personal']);
    Brand::factory()->create();

    $this->actingAs(User::factory()->create())->get('/new')->assertNotFound();
});

it('solo quien administra edita los datos de la marca', function (): void {
    $admin = User::factory()->create();
    $editor = User::factory()->create();
    $brand = Brand::factory()->withMember($admin)->withMember($editor, BrandRole::Editor)->create();

    $this->actingAs($editor)->get("/{$brand->slug}/profile")->assertNotFound();
    $this->actingAs($admin)->get("/{$brand->slug}/profile")->assertOk();

    $this->actingAs($admin);
    Filament::setTenant($brand);

    livewire(EditBrandProfile::class)
        ->fillForm(['name' => 'Nuevo nombre', 'timezone' => 'UTC'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($brand->refresh())
        ->name->toBe('Nuevo nombre')
        ->timezone->toBe('UTC')
        ->and(EditBrandProfile::getLabel())->toBe('Datos de la marca');
});
