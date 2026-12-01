{{-- $evidence list<Evidence> (usable only), $faces = name and avatar of every player it names. --}}
<div class="staff-evidence">
    @foreach ($evidence as $one)
        @if ($one->kind === 'link')
            <p class="staff-evidence__link">
                <x-link href="{{ url($one->url) }}" external>{{ $one->label }}</x-link>
                @if ($one->hint)
                    <span class="staff__meta">{{ $one->hint }}</span>
                @endif
            </p>
        @elseif ($one->kind === 'image')
            <figure class="staff-evidence__figure">
                <a href="{{ url($one->url) }}" data-lightbox="staff-evidence" data-lightbox-caption="{{ $one->label }}" hx-boost="false">
                    <img class="staff-evidence__image" src="{{ url($one->url) }}" alt="{{ $one->label }}" loading="lazy">
                </a>
                @if ($one->label !== '')
                    <figcaption class="staff__meta">{{ $one->label }}</figcaption>
                @endif
            </figure>
        @elseif ($one->kind === 'quote')
            @php($speaker = $faces[$one->playerId ?? 0] ?? null)
            <blockquote class="staff-evidence__quote">
                @if ($speaker)
                    <x-avatar size="sm" :src="$speaker['src']" alt="" :fallback="mb_strtoupper(mb_substr($speaker['name'], 0, 1))" />
                @endif
                <div class="staff-evidence__said">
                    @if ($one->author || $speaker || $one->at)
                        <footer class="staff__meta">{{ implode(' · ', array_filter([$one->author ?? $speaker['name'] ?? null, $one->at?->format('d.m.Y H:i')])) }}</footer>
                    @endif
                    @if ($one->markdown)
                        <x-typography-prose class="staff-evidence__text">{!! markdown()->parseMarkdown($one->label, remoteImages: false) !!}</x-typography-prose>
                    @else
                        <p class="staff-evidence__text">{{ $one->label }}</p>
                    @endif
                </div>
            </blockquote>
        @elseif ($one->kind === 'players')
            <div class="staff-evidence__players">
                <p class="staff-evidence__label">{{ $one->label }}@if ($one->hint) <span class="staff__meta">{{ $one->hint }}</span>@endif</p>
                <p class="staff-evidence__names" hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML">
                    @foreach ($one->playerIds as $id)
                        @if (isset($faces[$id]))
                            <a class="staff-evidence__person" href="{{ $to(['player' => $id]) }}">
                                <x-avatar size="sm" :src="$faces[$id]['src']" alt="" :fallback="mb_strtoupper(mb_substr($faces[$id]['name'], 0, 1))" />
                                <span>{{ $faces[$id]['name'] }}</span>
                            </a>
                        @endif
                    @endforeach
                </p>
            </div>
        @elseif ($one->kind === 'fragment')
            <x-disclosure :label="$one->label">
                <div hx-get="{{ url($one->fragment->path()) }}" hx-trigger="toggle from:closest details once" hx-swap="innerHTML" hx-select="unset" hx-disinherit="*" data-no-prefetch>
                    <x-skeleton width="100%" height="96px" />
                </div>
            </x-disclosure>
        @endif
    @endforeach
</div>
