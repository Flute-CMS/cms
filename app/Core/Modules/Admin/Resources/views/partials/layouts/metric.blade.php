<div class="metrics">
    @isset($title)
        <div class="metrics__title">
            {{ __($title) }}
        </div>
    @endisset
    <div class="metrics__grid">
        @foreach ($metrics as $key => $metric)
            <div class="metrics__item">
                <div class="metric">
                    <div class="metric__header">
                        @if($metric['icon'])
                            <div class="metric__icon">
                                <x-icon path="{{ str_contains($metric['icon'], '.') ? $metric['icon'] : 'ph.regular.' . $metric['icon'] }}" class="metric__icon-svg"></x-icon>
                            </div>
                        @endif
                        <span class="metric__label">{{ __($key) }}</span>
                    </div>
                    <div class="metric__body">
                        <div class="metric__row">
                            <div class="metric__number" data-odometer="metric:{{ $key }}">
                                {{ is_array($metric['value']) ? $metric['value']['value'] : $metric['value'] }}
                            </div>
                            @if (isset($metric['value']['diff']) && $metric['value']['diff'] != 0)
                                <div class="metric__trend {{ (float) $metric['value']['diff'] < 0 ? 'metric__trend--down' : 'metric__trend--up' }}">
                                    <x-icon
                                        path="sl.linear.{{ (float) $metric['value']['diff'] < 0 ? 'graph-down' : 'graph-up' }}"
                                        class="metric__trend-icon"
                                    ></x-icon>
                                    <span>{{ round($metric['value']['diff'], 2) }}%</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
