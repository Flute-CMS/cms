@php
    /**
     * Past updates from the audit log (UpdateAuditor rows, newest first).
     *
     * @var list<array{label: string, target: string, detail: string, tone: string, actor: string, when: string}> $history
     */
@endphp
<section class="up-card up-history" aria-labelledby="up-history-title">
    <header class="up-card__head">
        <h3 class="up-card__title" id="up-history-title">{{ __('admin-update.history.title') }}</h3>
        @if($history !== [])
            <a class="up-card__more" href="{{ url('/admin/journal?journal-table_filters%5Bentity%5D=update') }}">{{ __('admin-update.history.all') }}</a>
        @endif
    </header>

    @if($history === [])
        <p class="up-card__empty">{{ __('admin-update.history.empty') }}</p>
    @else
        <ol class="up-history__rows">
            @foreach($history as $item)
                <li class="up-history__row">
                    <span class="flute-dot flute-dot--{{ $item['tone'] }}" aria-hidden="true"></span>
                    <span class="up-history__what">
                        <span class="up-history__label">{{ $item['label'] }}</span>
                        @if($item['target'] !== '')
                            <span class="up-history__target">{{ $item['target'] }}</span>
                        @endif
                        @if($item['detail'] !== '')
                            <span class="up-history__detail">{{ $item['detail'] }}</span>
                        @endif
                    </span>
                    <span class="up-history__meta">{{ $item['actor'] }} · {{ $item['when'] }}</span>
                </li>
            @endforeach
        </ol>
    @endif
</section>
