<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Services\Media\MediaRequirements;
use App\Services\Media\MediaRule;

/**
 * Revisa los archivos de una publicación contra los requisitos de su red y tipo.
 * Devuelve los problemas en frases para el usuario (vacío si todo está bien).
 */
final readonly class ValidatePostMedia
{
    public function __construct(private MediaRequirements $requirements) {}

    /**
     * @return list<string>
     */
    public function handle(Post $post): array
    {
        $account = $post->socialAccount;

        if ($account === null) {
            return [];
        }

        $rule = $this->requirements->for($account->network, $post->type);
        $media = $post->media;
        $count = $media->count();
        $where = sprintf('%s (%s)', $account->network->label(), mb_strtolower($post->type->label()));

        $issues = match (true) {
            $count < $rule->minItems => [sprintf('%s necesita %s.', $where, $rule->minItems === 1 ? 'un archivo' : sprintf('al menos %d archivos', $rule->minItems))],
            $count > $rule->maxItems => [sprintf('%s admite %s.', $where, $rule->maxItems === 1 ? 'un solo archivo' : sprintf('hasta %d archivos', $rule->maxItems))],
            default => [],
        };

        if ($rule->videoAlone && $count > 1 && $media->contains('kind', MediaKind::Video)) {
            $issues[] = sprintf('En %s un video va solo, sin otros archivos.', $where);
        }

        foreach ($media as $asset) {
            array_push($issues, ...$this->assetIssues($asset, $rule, $where));
        }

        return $issues;
    }

    /**
     * @return list<string>
     */
    private function assetIssues(MediaAsset $asset, MediaRule $rule, string $where): array
    {
        $name = sprintf('«%s»', $asset->original_name);

        if ($asset->status !== MediaStatus::Ready || ! $asset->kind instanceof MediaKind) {
            return [sprintf('%s aún no está listo (%s).', $name, mb_strtolower($asset->status->label()))];
        }

        if (! $rule->allows($asset->kind)) {
            return [sprintf('%s no admite %s: %s.', $where, mb_strtolower($asset->kind->label()), $name)];
        }

        $isVideo = $asset->kind === MediaKind::Video;
        $issues = [];
        $maxMb = $isVideo ? $rule->videoMaxMb : $rule->imageMaxMb;

        if ((int) $asset->size_bytes > $maxMb * 1024 * 1024) {
            $issues[] = sprintf('%s pesa más de %d MB, el máximo de %s.', $name, $maxMb, $where);
        }

        if ((int) $asset->width < $rule->minWidth) {
            $issues[] = sprintf('%s mide %d px de ancho; %s pide al menos %d px.', $name, (int) $asset->width, $where, $rule->minWidth);
        }

        $ratioRange = $isVideo ? $rule->videoRatio : $rule->imageRatio;
        $ratio = $asset->aspectRatio();

        if ($ratioRange !== null && $ratio !== null && ! $this->between($ratio, $ratioRange)) {
            $issues[] = sprintf('%s tiene una proporción de %s; %s admite de %s a %s.', $name, $this->ratio($ratio), $where, $this->ratio($ratioRange[0]), $this->ratio($ratioRange[1]));
        }

        if ($isVideo && $rule->videoSeconds !== null && ! $this->between((float) $asset->durationSeconds(), $rule->videoSeconds)) {
            $issues[] = sprintf('%s dura %s s; %s admite de %d a %d s.', $name, $this->number((float) $asset->durationSeconds()), $where, ...$rule->videoSeconds);
        }

        if ($isVideo && $rule->frameRate !== null && $asset->frame_rate !== null && ! $this->between($asset->frame_rate, $rule->frameRate)) {
            $issues[] = sprintf('%s va a %s cuadros por segundo; %s admite de %s a %s.', $name, $this->number($asset->frame_rate), $where, $this->number($rule->frameRate[0]), $this->number($rule->frameRate[1]));
        }

        return $issues;
    }

    /**
     * Compara con dos decimales, los mismos que se muestran: 1,91:1 es 1,91 aunque mida 1,9104.
     *
     * @param  array{float|int, float|int}  $range
     */
    private function between(float $value, array $range): bool
    {
        $value = round($value, 2);

        return $value >= round($range[0], 2) && $value <= round($range[1], 2);
    }

    private function ratio(float $ratio): string
    {
        return $this->number($ratio).':1';
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }
}
