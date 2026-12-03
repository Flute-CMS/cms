@php
    /**
     * One palette row. $result AdminSearchResult, $query the term to highlight.
     * A URL navigates; data-action runs a surface action; data-search-tip refills the input with the next intent.
     */
    $action = $result->getAction();
    $tip = $result->getTip();
    $url = $result->getUrl();
    $image = $result->getImage();
    $meta = $result->getMeta();
@endphp
<li class="search-result-item">
    <a
        @if ($tip !== '')
            data-search-tip="{{ $tip }}" @if ($action) data-intent="{{ $action }}" @endif role="button" tabindex="-1"
        @elseif ($url !== '')
            href="{{ $url }}"
        @elseif ($action)
            data-action="{{ $action }}" role="button" tabindex="-1"
        @endif
        @if ($result->getRecord() !== '') data-record="{{ $result->getRecord() }}" @endif
        @if ($meta !== [])
            data-preview-title="{{ $result->getTitle() }}"
            data-preview-sub="{{ $result->getSubtitle() }}"
            @if ($image !== '') data-preview-image="{{ $image }}" @endif
            data-preview-meta="{{ json_encode($meta, JSON_UNESCAPED_UNICODE) }}"
        @endif
    >
        <span class="search-result-item__icon @if ($image !== '') is-image @endif">
            @if ($image !== '')
                <img src="{{ $image }}" alt="" loading="lazy">
            @else
                <x-icon :path="$result->getIcon() ?: 'sl.linear.file'" />
            @endif
        </span>
        <span class="search-result-item__content">
            <span class="search-result-item__title">{!! $result->getHighlightedTitle($query ?? '') !!}</span>
            @if ($result->getSubtitle() !== '')
                <span class="search-result-item__sub">{{ $result->getSubtitle() }}</span>
            @endif
        </span>
        @if ($result->getHint() !== '')
            <span class="search-result-item__hint">{{ $result->getHint() }}</span>
        @elseif ($tip !== '')
            <span class="search-result-item__hint">{{ trim($tip) }}</span>
        @endif
    </a>
</li>
