<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Enums\CalendarMode;
use Carbon\CarbonImmutable;

/**
 * Los días que muestra el calendario para una fecha y una vista, en la zona horaria de la marca.
 * Las semanas empiezan el lunes. El mes se completa con los días vecinos hasta cerrar sus semanas.
 */
final readonly class CalendarRange
{
    private function __construct(
        public CalendarMode $mode,
        /** Día de referencia (medianoche en la zona de la marca). */
        public CarbonImmutable $anchor,
        /** Primer día mostrado. */
        public CarbonImmutable $start,
        /** Último día mostrado. */
        public CarbonImmutable $end,
    ) {}

    public static function make(CalendarMode $mode, CarbonImmutable $anchor): self
    {
        $anchor = $anchor->startOfDay();

        return match ($mode) {
            CalendarMode::Week => new self($mode, $anchor, $anchor->startOfWeek(), $anchor->endOfWeek()->startOfDay()),
            CalendarMode::Month => new self($mode, $anchor, $anchor->startOfMonth()->startOfWeek(), $anchor->endOfMonth()->endOfWeek()->startOfDay()),
        };
    }

    /**
     * @return list<CarbonImmutable>
     */
    public function days(): array
    {
        $days = [];

        for ($day = $this->start; $day <= $this->end; $day = $day->addDay()) {
            $days[] = $day;
        }

        return $days;
    }

    /**
     * Desde el inicio del primer día hasta el inicio del día siguiente al último (en UTC), para consultar la base.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function utcBounds(): array
    {
        return [$this->start->utc(), $this->end->addDay()->utc()];
    }

    public function previous(): CarbonImmutable
    {
        return $this->mode === CalendarMode::Week ? $this->anchor->subWeek() : $this->anchor->subMonthNoOverflow();
    }

    public function next(): CarbonImmutable
    {
        return $this->mode === CalendarMode::Week ? $this->anchor->addWeek() : $this->anchor->addMonthNoOverflow();
    }

    public function title(): string
    {
        return match ($this->mode) {
            CalendarMode::Month => ucfirst($this->anchor->translatedFormat('F Y')),
            CalendarMode::Week => sprintf('%s – %s', $this->start->translatedFormat('j M'), $this->end->translatedFormat('j M Y')),
        };
    }
}
