{{-- Una publicación dentro de una celda del calendario. Recibe $post y $c (datos del chip). --}}
<a
    wire:key="post-{{ $post->id }}"
    href="{{ $c['url'] }}"
    @if ($c['movable']) draggable="true" x-on:dragstart="dragging = {{ $post->id }}" x-on:dragend="dragging = null; over = null" @endif
    style="display: block; margin-bottom: .25rem; padding: .25rem .375rem; border-left: 3px solid {{ $c['color'] }}; border-radius: .25rem; background: rgba(128,128,128,.12); font-size: .75rem; line-height: 1.2; text-decoration: none; color: inherit; overflow: hidden; {{ $c['movable'] ? 'cursor: grab;' : '' }}"
    title="{{ $post->caption }}"
>
    <strong>{{ $c['time'] }}</strong>
    {{ $post->socialAccount?->network->label() }}
    <span style="opacity: .7;">· {{ $post->status->label() }}</span>
    <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; opacity: .85;">{{ $post->caption ?: 'Sin texto' }}</div>
</a>
