<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Brand;
use App\Models\HashtagGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HashtagGroup>
 */
final class HashtagGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'name' => fake()->unique()->words(2, true),
            'hashtags' => ['verano', 'playa'],
        ];
    }
}
