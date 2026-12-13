<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Enums\Network;
use App\Exceptions\PublisherNotFound;

/** Devuelve el conector de cada red. */
final class PublisherRegistry
{
    /** @var array<string, Publisher> */
    private array $publishers = [];

    /**
     * @param  iterable<Publisher>  $publishers
     */
    public function __construct(iterable $publishers = [])
    {
        foreach ($publishers as $publisher) {
            $this->publishers[$publisher->network()->value] = $publisher;
        }
    }

    public function for(Network $network): Publisher
    {
        return $this->publishers[$network->value] ?? throw PublisherNotFound::for($network);
    }
}
