@php
    use App\Enums\CalendarMode;
    use App\Enums\PostStatus;

    $weekdays = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    $isMonth = $range->mode === CalendarMode::Month;

    $chip = function ($post) use ($timezone, $movable, $editUrl) {
        return [
            'time' => $post->scheduled_at?->setTimezone($timezone)->format('H:i'),
            'color' => $post->campaign?->color->hex() ?? '#9ca3af',
            'movable' => in_array($post->id, $movable, true),
            'url' => $editUrl($post),
        ];
    };
@endphp

<x-filament-panels::page>
    {{-- La cabecera fija de la semana necesita un fondo opaco, claro u oscuro según el tema --}}
    <style>
        .sp-week-head { background: #f9fafb; }
        .dark .sp-week-head { background: #18181b; }
    </style>
    <div
        x-data="{
            dragging: null,
            over: null,
            drop(day, hour = null) {
                if (this.dragging) { $wire.movePost(this.dragging, day, hour) }
                this.dragging = null
                this.over = null
            },
        }"
        style="display: flex; flex-direction: column; gap: 1rem;"
    >
        {{-- Barra: navegación, vista y filtros --}}
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem;">
            <x-filament::button color="gray" size="sm" wire:click="previous" icon="heroicon-m-chevron-left" label="Anterior" />
            <x-filament::button color="gray" size="sm" wire:click="today">Hoy</x-filament::button>
            <x-filament::button color="gray" size="sm" wire:click="next" icon="heroicon-m-chevron-right" label="Siguiente" />
            <strong style="font-size: 1.125rem; margin: 0 .5rem;">{{ $range->title() }}</strong>

            <div style="margin-left: auto; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center;">
                @foreach (CalendarMode::cases() as $mode)
                    <x-filament::button size="sm" :color="$range->mode === $mode ? 'primary' : 'gray'" wire:click="setMode('{{ $mode->value }}')">{{ $mode->label() }}</x-filament::button>
                @endforeach
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="campaign">
                        <option value="">Todas las campañas</option>
                        @foreach ($campaigns as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="account">
                        <option value="">Todas las cuentas</option>
                        @foreach ($accounts as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        </div>

        <div style="display: flex; gap: 1rem; align-items: flex-start;">
            <div style="flex: 1; min-width: 0;">
                @if ($isMonth)
                <div style="display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); border: 1px solid rgba(128,128,128,.3); border-radius: .5rem; overflow: hidden;">
                    @foreach ($weekdays as $name)
                        <div style="padding: .375rem .5rem; font-size: .75rem; font-weight: 600; opacity: .7; background: rgba(128,128,128,.08);">{{ $name }}</div>
                    @endforeach

                    @foreach ($range->days() as $day)
                        @php
                            $key = $day->format('Y-m-d');
                            $outside = $isMonth && $day->month !== $range->anchor->month;
                            $isToday = $key === $today;
                        @endphp
                        <div
                            wire:key="day-{{ $key }}"
                            x-on:dragover.prevent="over = '{{ $key }}'"
                            x-on:dragleave="over === '{{ $key }}' && (over = null)"
                            x-on:drop.prevent="drop('{{ $key }}')"
                            x-bind:style="over === '{{ $key }}' ? 'background: rgba(59,130,246,.15)' : ''"
                            style="min-height: 7rem; padding: .25rem; border-top: 1px solid rgba(128,128,128,.2); border-left: 1px solid rgba(128,128,128,.12); {{ $outside ? 'opacity: .45;' : '' }}"
                        >
                            <div style="font-size: .75rem; padding: 0 .25rem .25rem; {{ $isToday ? 'font-weight: 700; color: #3b82f6;' : 'opacity: .75;' }}">{{ $day->day }}</div>

                            @foreach ($postsByDay[$key] ?? [] as $post)
                                @include('filament.pages.partials.calendar-chip', ['post' => $post, 'c' => $chip($post)])
                            @endforeach
                        </div>
                    @endforeach
                </div>
                @else
                {{-- Semana: una fila por hora; abre en las 07:00 y se desplaza al resto del día --}}
                <div
                    x-init="$nextTick(() => { const row = $refs.hour7; if (row) { $el.scrollTop = row.offsetTop - 32 } })"
                    style="max-height: 38rem; overflow-y: auto; border: 1px solid rgba(128,128,128,.3); border-radius: .5rem;"
                >
                    <div style="display: grid; grid-template-columns: 3.5rem repeat(7, minmax(0, 1fr));">
                        <div class="sp-week-head" style="position: sticky; top: 0; z-index: 1;"></div>
                        @foreach ($range->days() as $i => $day)
                            @php
                                $isToday = $day->format('Y-m-d') === $today;
                            @endphp
                            <div class="sp-week-head" style="position: sticky; top: 0; z-index: 1; padding: .375rem .5rem; font-size: .75rem; font-weight: 600; border-left: 1px solid rgba(128,128,128,.12); {{ $isToday ? 'color: #3b82f6;' : 'opacity: .8;' }}">
                                {{ $weekdays[$i] }} {{ $day->day }}
                            </div>
                        @endforeach

                        @foreach (range(0, 23) as $hour)
                            <div
                                @if ($hour === 7) x-ref="hour7" @endif
                                style="padding: .25rem .375rem; font-size: .7rem; opacity: .6; text-align: right; border-top: 1px solid rgba(128,128,128,.2);"
                            >{{ sprintf('%02d:00', $hour) }}</div>
                            @foreach ($range->days() as $day)
                                @php
                                    $key = $day->format('Y-m-d');
                                    $slot = $key.' '.sprintf('%02d', $hour);
                                @endphp
                                <div
                                    wire:key="slot-{{ $slot }}"
                                    x-on:dragover.prevent="over = '{{ $slot }}'"
                                    x-on:dragleave="over === '{{ $slot }}' && (over = null)"
                                    x-on:drop.prevent="drop('{{ $key }}', {{ $hour }})"
                                    x-bind:style="over === '{{ $slot }}' ? 'background: rgba(59,130,246,.15)' : ''"
                                    style="min-height: 2.5rem; padding: .125rem; border-top: 1px solid rgba(128,128,128,.2); border-left: 1px solid rgba(128,128,128,.12);"
                                >
                                    @foreach ($postsBySlot[$slot] ?? [] as $post)
                                        @include('filament.pages.partials.calendar-chip', ['post' => $post, 'c' => $chip($post)])
                                    @endforeach
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
                @endif
            </div>

            {{-- Publicaciones sin fecha: se arrastran a un día --}}
            <aside style="width: 14rem; flex: none; border: 1px solid rgba(128,128,128,.3); border-radius: .5rem; padding: .5rem;">
                <div style="font-size: .75rem; font-weight: 600; opacity: .7; margin-bottom: .5rem;">Sin fecha</div>
                @forelse ($unscheduled as $post)
                    @php($c = $chip($post))
                    <a
                        wire:key="unscheduled-{{ $post->id }}"
                        href="{{ $c['url'] }}"
                        @if ($c['movable']) draggable="true" x-on:dragstart="dragging = {{ $post->id }}" x-on:dragend="dragging = null; over = null" @endif
                        style="display: block; margin-bottom: .25rem; padding: .25rem .375rem; border-left: 3px solid {{ $c['color'] }}; border-radius: .25rem; background: rgba(128,128,128,.12); font-size: .75rem; text-decoration: none; color: inherit; {{ $c['movable'] ? 'cursor: grab;' : '' }}"
                    >
                        <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $post->caption ?: 'Sin texto' }}</div>
                        <span style="opacity: .7;">{{ $post->status->label() }}</span>
                    </a>
                @empty
                    <p style="font-size: .75rem; opacity: .6;">Todas tienen fecha.</p>
                @endforelse
            </aside>
        </div>
    </div>
</x-filament-panels::page>
