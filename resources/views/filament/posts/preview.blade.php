@php
    /** @var \App\Services\Publishing\PostPreview|null $preview */
    $ig = $preview?->network === \App\Enums\Network::Instagram;
    $first = $preview?->first();
    $disk = \Illuminate\Support\Facades\Storage::disk(\App\Models\MediaAsset::DISK);
    $thumb = $first?->thumbnail_path ? $disk->temporaryUrl($first->thumbnail_path, now()->addMinutes(30)) : null;
@endphp

<div style="max-width: 22rem; border: 1px solid rgba(128,128,128,.35); border-radius: .75rem; overflow: hidden; background: rgba(128,128,128,.06); font-size: .875rem;">
    @if ($preview === null)
        <p style="padding: 1rem; opacity: .7;">Elige una cuenta para ver cómo se verá la publicación.</p>
    @else
        <div style="display: flex; align-items: center; gap: .5rem; padding: .625rem .75rem;">
            <div style="width: 2rem; height: 2rem; border-radius: 9999px; background: rgba(128,128,128,.4); flex: none;"></div>
            <div style="min-width: 0;">
                <div style="font-weight: 600;">{{ $ig ? ($preview->username ?? $preview->name) : $preview->name }}</div>
                <div style="font-size: .75rem; opacity: .65;">{{ $preview->network?->label() }} · {{ $preview->type->label() }}</div>
            </div>
        </div>

        <div style="position: relative; aspect-ratio: {{ round($preview->frameRatio(), 4) }}; background: rgba(128,128,128,.25); display: flex; align-items: center; justify-content: center; overflow: hidden;">
            @if ($thumb)
                <img src="{{ $thumb }}" alt="" style="width: 100%; height: 100%; object-fit: cover;">
            @else
                <span style="opacity: .6;">Sin imagen</span>
            @endif

            @if ($preview->isCarousel())
                <span style="position: absolute; top: .5rem; right: .5rem; padding: .125rem .5rem; border-radius: 9999px; background: rgba(0,0,0,.65); color: #fff; font-size: .75rem;">1/{{ count($preview->media) }}</span>
            @endif
            @if ($first?->kind === \App\Enums\MediaKind::Video)
                <span style="position: absolute; bottom: .5rem; left: .5rem; padding: .125rem .5rem; border-radius: 9999px; background: rgba(0,0,0,.65); color: #fff; font-size: .75rem;">Video</span>
            @endif
        </div>

        @if ($preview->showsCaption())
            <div style="padding: .625rem .75rem; white-space: pre-line; word-break: break-word;">
                @if ($ig)<strong>{{ $preview->username ?? $preview->name }}</strong> @endif{{ $preview->visibleCaption() }}@if ($preview->isCaptionCut())… <span style="opacity: .6;">más</span>@endif
            </div>
        @endif

        @if ($preview->notes() !== [])
            <ul style="margin: 0; padding: .5rem .75rem .75rem 1.5rem; border-top: 1px solid rgba(128,128,128,.25); font-size: .75rem; opacity: .8; list-style: disc;">
                @foreach ($preview->notes() as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif
    @endif
</div>
