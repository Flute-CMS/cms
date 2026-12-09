<div class="fin-tl-wrap">
    @if (!$hasRows)
        <div class="bh-empty">
            <x-icon path="sl.linear.bill-list" />
            <p>{{ __('profile.edit.balance_history.empty') }}</p>
            <small>{{ __('profile.edit.balance_history.empty_hint') }}</small>
        </div>
    @else
        <div class="fin-tl">
            @foreach ($groups as $group)
                <div class="tl-group">
                    <div class="tl-group__label">{{ $group['label'] }}</div>

                    <div class="tl-list">
                        @foreach ($group['rows'] as $row)
                            <div class="tl-item bh-c--{{ $row['color'] }}">
                                <span class="tl-node">
                                    <x-icon path="{{ $row['icon'] }}" />
                                </span>

                                <div class="tl-content">
                                    <div class="tl-head">
                                        <span class="tl-title">{{ $row['title'] }}</span>
                                        <span class="tl-amount {{ $row['isCredit'] ? 'is-credit' : 'is-debit' }}">
                                            {{ $row['isCredit'] ? '+' : '−' }}{{ number_format(abs($row['amount']), 2) }} {{ $currency }}
                                        </span>
                                    </div>

                                    @if ($row['description'])
                                        <span class="tl-desc">{{ $row['description'] }}</span>
                                    @endif

                                    <div class="tl-meta">
                                        <span>{{ $row['time'] }}</span>
                                        <span class="tl-sep">·</span>
                                        <span>{{ __('profile.edit.balance_history.balance_after', ['amount' => format_amount((float) $row['balanceAfter']) . ' ' . $currency]) }}</span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div class="bh-foot">
            <span class="bh-foot__info">
                {{ __('profile.edit.balance_history.showing', ['from' => $rangeFrom, 'to' => $rangeTo, 'total' => $total]) }}
            </span>

            @if ($totalPages > 1)
                @include('flute::components.profile-tabs.edit._table-pager-native', [
                    'wireSurface' => $wireSurface,
                    'page' => $page,
                    'totalPages' => $totalPages,
                ])
            @endif
        </div>
    @endif
</div>
