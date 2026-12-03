<div class="staff-kpi-card" data-staff-kpi-card>
    <div class="staff-kpi-card__head">
        <span class="staff-kpi-card__days">{{ $days }}</span>
        <x-badge :type="$verdict[0] === 'muted' ? 'default' : $verdict[0]" soft size="sm">{{ $verdict[1] }}</x-badge>
    </div>
    @if ($checks !== [])
        <ul class="staff-kpi-card__checks">
            @foreach ($checks as $check)
                <li class="staff-kpi-card__check">
                    <div class="staff-kpi-card__line">
                        <span>{{ $check['label'] }}</span>
                        <span class="staff-kpi-card__now">{{ $check['now'] }}</span>
                    </div>
                    @if ($check['progress'] !== null)
                        <x-progress-bar :value="$check['progress']" size="sm"
                            :variant="$check['ok'] === true ? 'success' : 'accent'"
                            :label="null" aria-label="{{ $check['label'] }}" />
                    @endif
                </li>
            @endforeach
        </ul>
    @elseif ($values !== [])
        <x-facts :items="$values" />
    @else
        <p class="staff-kpi-card__muted">{{ __('staff_kpi.card.no_norm') }}</p>
    @endif
    @if ($last !== null)
        <p class="staff-kpi-card__last">
            {{ __('staff_kpi.card.last', ['days' => $last['days'], 'result' => $last['verdict']]) }}@if ($last['reward'] !== null) · {{ __('staff_kpi.card.reward', ['sum' => $last['reward']]) }}@endif @if ($last['warn']) · {{ __('staff_kpi.card.warned') }}@endif
        </p>
    @endif
</div>
