<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\User;
use App\Notifications\MediaExpiring;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Retención de medios (política del plan), en tres pasos:
 *  1. Publicado: si todas las publicaciones que usan un archivo están publicadas hace más de N días,
 *     se borra el original; quedan la miniatura y el registro.
 *  2. Sin usar: un archivo que ninguna publicación usa caduca a los M días y se borra entero.
 *  3. Aviso: unos días antes de caducar se avisa por correo, una sola vez.
 * Cada regla con 0 días queda desactivada.
 */
final class PruneMedia
{
    /**
     * @return array{pruned: int, expired: int, warned: int}
     */
    public function handle(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $publishedDays = config()->integer('media.retention.published_days');
        $unusedDays = config()->integer('media.retention.unused_days');
        $warnDays = config()->integer('media.retention.warn_days');

        return [
            'pruned' => $publishedDays > 0 ? $this->pruneOriginals($now->subDays($publishedDays), $now) : 0,
            'expired' => $unusedDays > 0 ? $this->expireUnused($now->subDays($unusedDays)) : 0,
            'warned' => $unusedDays > 0 && $warnDays > 0 ? $this->warn($now->subDays($unusedDays), $now->subDays($unusedDays - $warnDays), $now) : 0,
        ];
    }

    private function pruneOriginals(CarbonImmutable $cutoff, CarbonImmutable $now): int
    {
        $count = 0;

        MediaAsset::query()
            ->whereNull('original_pruned_at')
            ->whereHas('posts')
            // Ninguna publicación que lo use está sin publicar o se publicó hace poco.
            ->whereDoesntHave('posts', static function (Builder $query) use ($cutoff): void {
                $query->where(static function (Builder $query) use ($cutoff): void {
                    $query->where('status', '!=', PostStatus::Published)
                        ->orWhereNull('published_at')
                        ->orWhere('published_at', '>', $cutoff);
                });
            })
            ->each(static function (MediaAsset $asset) use (&$count, $now): void {
                Storage::disk(MediaAsset::DISK)->delete($asset->path);
                $asset->forceFill(['original_pruned_at' => $now])->save();
                $count++;
            });

        return $count;
    }

    private function expireUnused(CarbonImmutable $cutoff): int
    {
        $count = 0;

        $this->unused()
            ->where('created_at', '<', $cutoff)
            // El evento `deleted` del modelo borra sus archivos del bucket.
            ->each(static function (MediaAsset $asset) use (&$count): void {
                $asset->delete();
                $count++;
            });

        return $count;
    }

    /** Avisa de lo que caduca entre ahora y los próximos días; uno por persona y marca. */
    private function warn(CarbonImmutable $expiresBefore, CarbonImmutable $warnFrom, CarbonImmutable $now): int
    {
        $assets = $this->unused()
            ->whereNull('expiry_notified_at')
            ->where('created_at', '>=', $expiresBefore)
            ->where('created_at', '<', $warnFrom)
            ->with(['brand', 'uploader'])
            ->get();

        // Un correo por marca y persona que subió; lo que no tiene autor va a la administración.
        $groups = $assets->groupBy(static fn (MediaAsset $asset): string => $asset->brand_id.'/'.($asset->uploaded_by ?? 'admin'));

        foreach ($groups as $group) {
            /** @var MediaAsset $first */
            $first = $group->first();
            $recipients = $first->uploader instanceof User ? [$first->uploader] : $this->admins($first->brand);

            Notification::send($recipients, new MediaExpiring($first->brand, $group->count(), config()->integer('media.retention.warn_days')));
        }

        MediaAsset::query()->whereKey($assets->modelKeys())->update(['expiry_notified_at' => $now]);

        return $assets->count();
    }

    /**
     * @return Builder<MediaAsset>
     */
    private function unused(): Builder
    {
        return MediaAsset::query()->whereDoesntHave('posts');
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function admins(Brand $brand): \Illuminate\Support\Collection
    {
        return $brand->members()->wherePivot('role', BrandRole::Admin)->get()->toBase();
    }
}
