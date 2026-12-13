<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Brand>
 */
final class BrandFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'timezone' => 'America/Lima',
        ];
    }

    /** Agrega un miembro con el rol indicado. */
    public function withMember(User $user, BrandRole $role = BrandRole::Admin): static
    {
        return $this->afterCreating(static function (Brand $brand) use ($user, $role): void {
            $brand->members()->attach($user, ['role' => $role]);
        });
    }
}
