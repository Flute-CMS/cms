<section class="staff-kpi-board" data-staff-kpi-board>
    <header class="staff-kpi-board__head">
        <div class="staff-kpi-board__when">
            <h2 class="staff-kpi-board__title">{{ __('staff_kpi.admin.team.now', ['days' => $days]) }}</h2>
            <p class="staff-kpi-board__left">{{ __('staff_kpi.admin.team.left', ['n' => $left]) }}</p>
            <div class="staff-kpi-board__clock" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $elapsed }}" aria-label="{{ __('staff_kpi.admin.team.elapsed') }}"><span style="width: {{ $elapsed }}%"></span></div>
        </div>
        <dl class="staff-kpi-board__sum">
            <div><dt>{{ __('staff_kpi.admin.team.sum.staff') }}</dt><dd>{{ $total }}</dd></div>
            @if ($groups !== [])
            <div data-tone="success"><dt>{{ __('staff_kpi.admin.team.sum.met') }}</dt><dd>{{ $count['met'] }}</dd></div>
            <div><dt>{{ __('staff_kpi.admin.team.sum.pace') }}</dt><dd>{{ $count['pace'] }}</dd></div>
            <div @if ($count['behind'] + $count['missed'] > 0) data-tone="warning" @endif><dt>{{ __('staff_kpi.admin.team.sum.behind') }}</dt><dd>{{ $count['behind'] + $count['missed'] }}</dd></div>
            @endif
        </dl>
    </header>

    @foreach ($groups as $group => $rows)
        <div class="staff-kpi-board__group">
            <h3 class="staff-kpi-board__group-name">{{ $group }}<span>{{ count($rows) }}</span></h3>
            <ul class="staff-kpi-board__rows">
                @foreach ($rows as $row)
                    <li class="staff-kpi-row">
                        <a class="staff-kpi-row__who" href="{{ $row['href'] }}">{{ $row['name'] }}</a>
                        <span class="flute-badge flute-badge--{{ $row['tone'] }} staff-kpi-row__state">{{ $row['word'] }}</span>
                        @include('admin-staff-kpi::checks', ['checks' => $row['checks']])
                        <span class="staff-kpi-row__reward" @if ($row['reward'] !== null) data-tooltip="{{ __('staff_kpi.admin.team.reward_tip') }}" @endif>{{ $row['reward'] ?? '' }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach

    @if ($groups === [] && $unrated === [])
        <p class="staff-kpi-board__none">{{ __('staff_kpi.admin.table.empty_hint') }}</p>
    @endif

    @if ($unrated !== [])
        <p class="staff-kpi-board__unrated">
            <span>{{ __('staff_kpi.admin.team.unrated', ['n' => count($unrated)]) }}</span>
            {{ implode(', ', array_slice($unrated, 0, 8)) }}@if (count($unrated) > 8) {{ __('staff_kpi.admin.team.more', ['n' => count($unrated) - 8]) }}@endif
            @if ($normsUrl)<a href="{{ $normsUrl }}">{{ __('staff_kpi.admin.list.no_norms_action') }}</a>@endif
        </p>
    @endif
</section>
