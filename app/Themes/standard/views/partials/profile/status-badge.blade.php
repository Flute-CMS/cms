{{-- One status badge (PLAYER_BADGE surface); $strip = restriction summary that expands inline. --}}
@php
    /** @var \Flute\Core\Players\Values\Badge $badge */
    $strip = $strip ?? false;
    $rows = [];
    foreach ($badge->details as $row) {
        if (is_string($row) && $row !== '') {
            $rows[] = ['title' => $row, 'meta' => '', 'until' => ''];
        } elseif (is_array($row) && isset($row['title'])) {
            $rows[] = ['title' => (string) $row['title'], 'meta' => (string) ($row['meta'] ?? ''), 'until' => (string) ($row['until'] ?? '')];
        }
    }
    $tone = in_array($badge->tone, ['danger', 'warning', 'success'], true) ? $badge->tone : 'neutral';
    $icon = $badge->icon ?: ($strip ? 'sl.linear.danger-triangle' : null);
    if (count($rows) > 1) {
        $summary = __('profile.status.servers', [':count' => count($rows)]);
    } else {
        $summary = ($rows[0]['until'] ?? '') !== '' ? $rows[0]['until'] : ($rows[0]['title'] ?? '');
    }
    $html = static fn(string $s) => new \Illuminate\Support\HtmlString($s);
    ob_start();
@endphp
<ul class="profile-status__rows">
    @foreach ($rows as $row)
        <li class="profile-status__row">
            <span class="profile-status__row-main">
                <span class="profile-status__row-title">{{ $row['title'] }}</span>
                @if ($row['meta'] !== '')
                    <span class="profile-status__row-meta">{{ $row['meta'] }}</span>
                @endif
            </span>
            @if ($row['until'] !== '')
                <span class="profile-status__row-until">{{ $row['until'] }}</span>
            @endif
        </li>
    @endforeach
</ul>
@php $rowsHtml = $html(ob_get_clean()); ob_start(); @endphp
@if ($strip)
    <span class="profile-status__alert-icon" aria-hidden="true"><x-icon :path="$icon" /></span>
    <span class="profile-status__alert-text">
        <span class="profile-status__alert-label">{{ $badge->label }}</span>
        @if ($summary !== '')
            <span class="profile-status__alert-summary">{{ $summary }}</span>
        @endif
    </span>
@else
    @if ($icon)
        <x-icon :path="$icon" aria-hidden="true" />
    @endif
    <span class="profile-tag__name">{{ $badge->label }}</span>
@endif
@php $head = $html(trim(ob_get_clean())); @endphp

@if ($strip && $rows !== [])
    {{-- Class on a wrapper: a class passed to <x-disclosure> leaks into its nested <x-icon>. --}}
    <div class="profile-status__alert profile-status__alert--{{ $tone }}"><x-disclosure :label="$head">{{ $rowsHtml }}</x-disclosure></div>
@elseif ($strip)
    <div class="profile-status__alert profile-status__alert--{{ $tone }} profile-status__alert--static">{{ $head }}</div>
@elseif ($rows !== [])
    <x-popover :id="'profile-status-' . substr(md5($badge->id), 0, 10)" placement="bottom" align=".profile-card__tags"
        :heading="$badge->label" :trigger="$head" class="profile-tag profile-tag--{{ $tone }} profile-status__trigger">
        {{ $rowsHtml }}
    </x-popover>
@else
    <span class="profile-tag profile-tag--{{ $tone }}">{{ $head }}</span>
@endif
