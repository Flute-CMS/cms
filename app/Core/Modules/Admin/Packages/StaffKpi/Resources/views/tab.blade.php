<div class="flute-ui-stack flute-ui-stack--vertical flute-ui-stack--gap-lg" data-staff-kpi-tab>
    <section class="flute-ui-stack flute-ui-stack--vertical flute-ui-stack--gap-sm">
        <h3 class="flute-ui-card__title">{{ __('staff_kpi.tab_now', ['days' => $liveDays]) }}</h3>
        <p class="flute-cell-muted">{{ $group }}</p>
        @if ($live === null)
            <p>{{ __('staff_kpi.not_staff_now') }}</p>
        @else
            @php [$tone, $word] = \Flute\Core\Moderation\Kpi\Present::live($live); @endphp
            <p><span class="flute-badge flute-badge--{{ $tone }}">{{ $word }}</span></p>
            @include('admin-staff-kpi::checks', ['checks' => $liveChecks, 'elapsed' => (int) round(\Flute\Core\Moderation\Kpi\Periods::elapsed() * 100)])
            @if ($liveChecks === [])
            <dl class="flute-facts flute-facts--split">
                @foreach ($liveValues as $fact)
                    <div class="flute-facts__row">
                        <dt class="flute-facts__label">{{ $fact['label'] }}</dt>
                        <dd class="flute-facts__value">{{ $fact['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
            @endif
        @endif
    </section>

    @if ($rows !== [])
        @if ($chart['series'] !== [] && count($chart['labels']) > 1)
            <section class="flute-ui-stack flute-ui-stack--vertical flute-ui-stack--gap-sm">
                <h3 class="flute-ui-card__title">{{ __('staff_kpi.tab_trend') }}</h3>
                <x-admin::chart type="bar" :labels="$chart['labels']" :series="$chart['series']" key="staff-kpi-trend" />
            </section>
        @endif

        <section class="flute-ui-stack flute-ui-stack--vertical flute-ui-stack--gap-sm">
            <h3 class="flute-ui-card__title">{{ __('staff_kpi.tab_past') }}</h3>
            <div class="flute-table">
                <div class="flute-table__scroll">
                    <table class="flute-table__grid">
                        <thead>
                            <tr>
                                <th class="flute-table__th flute-table__th--left">{{ __('staff_kpi.admin.list.columns.days') }}</th>
                                <th class="flute-table__th flute-table__th--left">{{ __('staff_kpi.admin.table.state') }}</th>
                                <th class="flute-table__th flute-table__th--right">{{ __('staff_kpi.admin.table.reward') }}</th>
                                <th class="flute-table__th flute-table__th--left">{{ __('staff_kpi.admin.table.warn') }}</th>
                                <th class="flute-table__th flute-table__th--left">{{ __('staff_kpi.admin.table.decision') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $item)
                                @php $row = $item['row']; @endphp
                                <tr class="flute-table__row">
                                    <td class="flute-table__td flute-table__td--left" data-label="{{ __('staff_kpi.admin.list.columns.days') }}">{{ $item['days'] }}@unless ($item['closed']) · {{ __('staff_kpi.status.draft') }}@endunless</td>
                                    <td class="flute-table__td flute-table__td--left" data-label="{{ __('staff_kpi.admin.table.state') }}"><span class="flute-badge flute-badge--{{ $item['verdict'][0] }}">{{ $item['verdict'][1] }}</span></td>
                                    <td class="flute-table__td flute-table__td--right" data-label="{{ __('staff_kpi.admin.table.reward') }}">{{ $row->reward === null ? '—' : number_format((float) $row->reward, 2, ',', ' ') }}</td>
                                    <td class="flute-table__td flute-table__td--left" data-label="{{ __('staff_kpi.admin.table.warn') }}">{{ $row->warn ? __('staff_kpi.admin.table.warn_yes') : '—' }}</td>
                                    <td class="flute-table__td flute-table__td--left" data-label="{{ __('staff_kpi.admin.table.decision') }}">
                                        {{ __('staff_kpi.decision.' . $row->decision) }}
                                        @if ($item['decidable'])
                                            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--sm"
                                                data-flute-surface-open="{{ $surface }}" data-row-id="{{ $row->id }}" data-surface-params='@json(['type' => 'modal'])'>
                                                <span class="flute-ui-button__label">{{ __('staff_kpi.admin.row.open') }}</span>
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
</div>
