@if ($checks !== [])
    <ul class="staff-kpi-row__checks">
        @foreach ($checks as $check)
            <li class="staff-kpi-check" data-ok="{{ $check['ok'] === true ? 'yes' : ($check['ok'] === false ? 'no' : 'unknown') }}">
                <span class="staff-kpi-check__label">{{ $check['label'] }}</span>
                <span class="staff-kpi-check__now">{{ $check['now'] }}</span>
                @if ($check['progress'] !== null)
                    <span class="staff-kpi-check__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $check['progress'] }}" aria-label="{{ $check['label'] }}">
                        <span style="width: {{ $check['progress'] }}%"></span>
                        @if ($check['paced'])
                            <i style="left: {{ $elapsed }}%" data-tooltip="{{ __('staff_kpi.admin.team.pace_mark') }}"></i>
                        @endif
                    </span>
                @endif
            </li>
        @endforeach
    </ul>
@endif
