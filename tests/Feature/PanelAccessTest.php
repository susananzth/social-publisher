<?php

declare(strict_types=1);

use App\Models\User;

it('redirige al login a quien no inició sesión', function (): void {
    $this->get('/')->assertRedirect('/login');
});

it('muestra el login', function (): void {
    $this->get('/login')->assertOk();
});

it('deja entrar al panel a un usuario con cuenta', function (): void {
    $this->actingAs(User::factory()->create())->get('/')->assertOk();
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
