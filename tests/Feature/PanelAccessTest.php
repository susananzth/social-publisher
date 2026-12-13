<?php

declare(strict_types=1);

use App\Models\User;

it('redirige al login a quien no inició sesión', function (): void {
    $this->get('/')->assertRedirect('/login');
});

it('muestra el login', function (): void {
    $this->get('/login')->assertOk();
});

it('ofrece crear marca a la administración de la plataforma sin marcas', function (): void {
    config(['social.admin_emails' => ['admin@example.com']]);

    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']))->get('/')->assertRedirect('/new');
});

it('solo los administradores de la plataforma ven Horizon y Pulse', function (): void {
    config(['social.admin_emails' => ['Admin@Example.com']]);

    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $user = User::factory()->create();

    $this->actingAs($admin)->get('/horizon')->assertOk();
    $this->actingAs($admin)->get('/pulse')->assertOk();
    $this->actingAs($user)->get('/horizon')->assertForbidden();
    $this->actingAs($user)->get('/pulse')->assertForbidden();
});
