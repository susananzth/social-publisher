<?php

declare(strict_types=1);

namespace App\Actions\Brands;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Crea una marca y deja a quien la crea como administrador. */
final class CreateBrand
{
    public function handle(User $owner, string $name, string $timezone): Brand
    {
        return DB::transaction(function () use ($owner, $name, $timezone): Brand {
            $brand = Brand::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'timezone' => $timezone,
            ]);

            $brand->members()->attach($owner, ['role' => BrandRole::Admin]);

            return $brand;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $base = $base === '' ? 'marca' : $base;
        $slug = $base;

        for ($i = 2; Brand::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
