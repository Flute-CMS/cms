@php($row ??= [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ $row['title'] ?? '' }}</span>
    @if(!empty($row['reason']))
        <span class="flute-titledesc__desc flute-titledesc__desc--line">
            <span
                class="flute-titledesc__clip flute-titledesc__desc--danger"
                data-tooltip="{{ trim($row['reason'] . ' ' . ($row['fix'] ?? '')) }}"
            >{{ $row['reason'] }}</span>
            @if(!empty($row['errorsUrl']))
                <a class="flute-link" href="{{ $row['errorsUrl'] }}">{{ __('admin-diagnostics.scheduler.open_errors') }}</a>
            @endif
        </span>
    @endif
</div>
