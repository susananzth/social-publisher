<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Network;
use App\Enums\SocialAccountStatus;
use App\Models\Brand;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialAccount>
 */
final class SocialAccountFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'network' => Network::Instagram,
            'external_id' => (string) fake()->unique()->numberBetween(10_000_000, 99_999_999),
            'name' => fake()->company(),
            'username' => fake()->userName(),
            'access_token' => 'fake-token',
            'token_expires_at' => now()->addDays(60),
            'status' => SocialAccountStatus::Connected,
        ];
    }

    public function facebook(): static
    {
        return $this->state(['network' => Network::Facebook, 'username' => null]);
    }

    public function needsReconnect(): static
    {
        return $this->state(['status' => SocialAccountStatus::NeedsReconnect, 'token_expires_at' => now()->subDay()]);
    }
}
