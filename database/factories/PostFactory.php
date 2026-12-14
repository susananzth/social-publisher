<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
final class PostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'type' => PostType::Feed,
            'caption' => fake()->sentence(12),
            'status' => PostStatus::Draft,
        ];
    }

    /** Con una cuenta; la publicación queda en la marca de esa cuenta. */
    public function forAccount(?SocialAccount $account = null): static
    {
        return $this->state(function (array $attributes) use ($account): array {
            if (! $account instanceof SocialAccount) {
                $brand = $attributes['brand_id'];
                $brandId = $brand instanceof Factory ? Brand::factory()->createOne()->id : $brand;
                $account = SocialAccount::factory()->create(['brand_id' => $brandId]);
            }

            return ['brand_id' => $account->brand_id, 'social_account_id' => $account->id];
        });
    }

    /** Con archivos de la biblioteca, en ese orden (de la misma marca). */
    public function withMedia(MediaAssetFactory|MediaAsset ...$media): static
    {
        return $this->afterCreating(static function (Post $post) use ($media): void {
            foreach (array_values($media) as $position => $asset) {
                $asset = $asset instanceof MediaAsset ? $asset : $asset->createOne(['brand_id' => $post->brand_id]);
                $post->media()->attach($asset, ['position' => $position]);
            }
        });
    }

    public function inStatus(PostStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    /** Lista para publicar: con cuenta, programada y con la hora ya cumplida. */
    public function due(): static
    {
        return $this->forAccount()->state([
            'status' => PostStatus::Scheduled,
            'scheduled_at' => now()->subMinute(),
        ]);
    }
}
