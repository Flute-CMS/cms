<div class="fin-tl-wrap">
    @if (!$hasRows)
        <div class="bh-empty">
            <x-icon path="sl.linear.card" />
            <p>{{ __('profile.edit.payments.empty') }}</p>
            <small>{{ __('profile.edit.payments.empty_hint') }}</small>
        </div>
    @else
        <div class="fin-tl">
            @foreach ($groups as $group)
                <div class="tl-group">
                    <div class="tl-group__label">{{ $group['label'] }}</div>

                    <div class="tl-list">
                        @foreach ($group['rows'] as $row)
                            <div class="tl-item {{ $row['isPaid'] ? 'bh-c--success' : 'bh-c--warning' }}">
                                <span class="tl-node">
                                    <x-icon path="sl.linear.card" />
                                </span>

                                <div class="tl-content">
                                    <div class="tl-head">
                                        <span class="tl-title">{{ $row['gateway'] }}</span>
                                        <div class="tl-amount-wrap">
                                            <span class="tl-amount">{{ number_format($row['amount'], 2) }} {{ $row['currency'] }}</span>
                                            @if ($row['originalAmount'] && $row['originalAmount'] != $row['amount'])
                                                <span class="pmt-amount__orig">{{ number_format($row['originalAmount'], 2) }} {{ $row['currency'] }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    @if ($row['promo'])
                                        <span class="tl-desc">
                                            <span class="pmt-amount__promo">{{ $row['promo']['code'] }}
                                                ({{ $row['promo']['type'] === 'percentage' ? '−' . number_format($row['promo']['value'], 0) . '%' : '−' . number_format($row['promo']['value'], 2) }})</span>
                                        </span>
                                    @endif

                                    <div class="tl-meta">
                                        <span class="pmt-badge {{ $row['isPaid'] ? 'pmt-badge--ok' : 'pmt-badge--pending' }}">
                                            <x-icon path="{{ $row['isPaid'] ? 'sl.linear.check-circle' : 'sl.linear.clock-circle' }}" />
                                            {{ match (true) {
                                                $row['isPaid'] => __('profile.edit.payments.status.paid'),
                                                ($row['status'] ?? '') === 'review' => __('profile.edit.payments.status.review'),
                                                ($row['status'] ?? '') === 'failed' => __('profile.edit.payments.status.failed'),
                                                default => __('profile.edit.payments.status.pending'),
                                            } }}
                                        </span>
                                        <span class="tl-sep">·</span>
                                        <span>{{ $row['date'] }}, {{ $row['time'] }}</span>
                                        <span class="tl-sep">·</span>
                                        <span class="tl-id">#{{ $row['transactionId'] }}</span>
                                        @if (!$row['isPaid'] && $row['payUrl'])
                                            <span class="tl-sep">·</span>
                                            <a class="pmt-pay" href="{{ $row['payUrl'] }}" target="_blank" rel="noopener">
                                                {{ in_array($row['status'] ?? '', ['review', 'failed'], true) ? __('def.details') : __('def.pay') }}
                                                <x-icon path="sl.linear.arrow-right-up" />
                                            </a>
                                        @endif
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
