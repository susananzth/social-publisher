<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Media\PruneMedia;
use App\Actions\Media\SweepOrphanMedia;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Aplica la retención de medios: borra originales ya publicados, archivos sin usar y huérfanos del bucket, y avisa antes. */
#[Signature('media:prune')]
#[Description('Aplica la retención de medios (originales publicados, archivos sin usar, huérfanos y avisos)')]
final class PruneMediaCommand extends Command
{
    public function handle(PruneMedia $prune, SweepOrphanMedia $sweep): int
    {
        $result = $prune->handle();
        $orphans = $sweep->handle();

        $this->info(sprintf(
            '%d originales borrados, %d archivos caducados, %d avisados, %d huérfanos borrados.',
            $result['pruned'],
            $result['expired'],
            $result['warned'],
            $orphans,
        ));

        return self::SUCCESS;
    }
}
