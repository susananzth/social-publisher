<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Models\Brand;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Datos falsos para desarrollo. Nunca datos reales. */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->create(['name' => 'Admin de prueba', 'email' => 'test@example.com']);
        $editor = User::factory()->create(['name' => 'Editor de prueba', 'email' => 'editor@example.com']);
        $client = User::factory()->create(['name' => 'Cliente de prueba', 'email' => 'cliente@example.com']);

        $brand = Brand::factory()
            ->withMember($admin, BrandRole::Admin)
            ->withMember($editor, BrandRole::Editor)
            ->withMember($client, BrandRole::Client)
            ->create(['name' => 'Marca de prueba', 'slug' => 'marca-de-prueba']);

        $instagram = SocialAccount::factory()->for($brand)->create(['name' => 'Instagram de prueba']);
        SocialAccount::factory()->facebook()->for($brand)->create(['name' => 'Página de prueba']);

        foreach ([PostStatus::Draft, PostStatus::InReview, PostStatus::Approved] as $status) {
            Post::factory()->for($brand)->forAccount($instagram)->inStatus($status)->create(['created_by' => $editor->id]);
        }
    }
}
