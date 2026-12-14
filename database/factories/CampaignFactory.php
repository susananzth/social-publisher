<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignColor;
use App\Models\Brand;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
final class CampaignFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'name' => fake()->unique()->words(3, true),
            'color' => CampaignColor::Blue,
        ];
    }
}
