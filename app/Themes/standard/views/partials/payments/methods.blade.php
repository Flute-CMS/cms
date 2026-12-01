@php
    // lk.methods_grouped: a gateway's methods sit under its own name; otherwise one list where each method names its gateway.
    $grouped = (bool) config('lk.methods_grouped', true);
@endphp

<section class="lk-section" aria-labelledby="lk-method-title">
    <h3 class="lk-section__title" id="lk-method-title">{{ __('lk.select_gateway') }}</h3>

    @foreach ($currencyGateways as $currCode => $gateways)
        @php
            $isCurrent = $currCode === $currency;
            // Adjacent gateways without methods share one grid; a gateway with methods is its own block.
            $blocks = [];
            foreach ($gateways as $key => $gw) {
                $methods = $gw['methods'] ?? [];
                $rows = [];
                foreach ($methods ?: [null => null] as $methodId => $m) {
                    $rows[] = [$key, $gw, $m === null ? '' : (string) $methodId, $m];
                }
                $titled = $grouped && $methods !== [];
                $last = array_key_last($blocks);
                if (!$titled && $last !== null && $blocks[$last]['gw'] === null) {
                    array_push($blocks[$last]['rows'], ...$rows);
                } else {
                    $blocks[] = ['gw' => $titled ? $gw : null, 'rows' => $rows];
                }
            }
            $picked = false;
        @endphp
        <div class="lk-methods" data-lk-gateways="{{ $currCode }}" role="radiogroup"
            aria-labelledby="lk-method-title" @unless ($isCurrent) hidden @endunless>
            @foreach ($blocks as $block)
                @php
                    // One fee for the whole group is said once, on its name, not on every tile.
                    $fees = array_unique(array_map(static fn($r) => (float) ($r[3]['fee'] ?? $r[1]['fee'] ?? 0), $block['rows']));
                    $sharedFee = $block['gw'] && count($fees) === 1 && empty($block['gw']['open']) ? (float) reset($fees) : null;
                @endphp
                <div class="lk-mgroup">
                    @if ($block['gw'])
                        <p class="lk-mgroup__head">
                            @if ($block['gw']['image'])
                                <img class="lk-mgroup__logo" src="{{ $block['gw']['image'] }}" alt="" loading="lazy" />
                            @endif
                            <span class="lk-mgroup__name">{{ $block['gw']['name'] }}</span>
                            @if ($sharedFee !== null)
                                <span>· {{ $sharedFee > 0 ? __('lk.fee_percent', ['value' => $sharedFee + 0]) : __('lk.no_fee') }}</span>
                            @endif
                        </p>
                    @endif
                    <div class="lk-mgroup__grid">
                        @foreach ($block['rows'] as [$key, $gw, $methodId, $m])
                            @php
                                $fee = (float) ($m['fee'] ?? $gw['fee'] ?? 0);
                                $bonus = (float) ($m['bonus'] ?? $gw['bonus'] ?? 0);
                                $min = max((float) ($gw['minimum_amount'] ?? 0), (float) ($m['min'] ?? 0));
                                $max = (float) ($m['max'] ?? 0);
                                $logo = $m['icon'] ?? $gw['image'] ?? null;
                                $check = $isCurrent && !$picked && $defaultGateway === $key;
                                $picked = $picked || $check;
                                $feeText = $fee > 0 ? __('lk.fee_percent', ['value' => $fee + 0]) : __('lk.no_fee');
                            @endphp
                            <label class="lk-method">
                                <input type="radio" name="gateway" value="{{ $key }}" class="lk-method__radio"
                                    @if ($methodId !== '') data-lk-method="{{ $methodId }}" @endif
                                    data-lk-kind="{{ $gw['kind'] ?? 'page' }}"
                                    @if ($min > 0) data-lk-min="{{ $min + 0 }}" @endif
                                    @if ($max > 0) data-lk-max="{{ $max + 0 }}" @endif
                                    @checked($check) @disabled(!$isCurrent) />
                                <span class="lk-method__logo">
                                    @if ($logo)
                                        <img src="{{ $logo }}" alt="" loading="lazy" />
                                    @else
                                        <x-icon path="sl.linear.card" />
                                    @endif
                                </span>
                                <span class="lk-method__body">
                                    <span class="lk-method__name">{{ $m['name'] ?? $gw['name'] }}</span>
                                    @if ($sharedFee === null)
                                        <span class="lk-method__meta">
                                            @if ($m !== null && !$grouped)
                                                {{ $gw['name'] }} ·
                                            @endif
                                            {{ !empty($gw['open']) ? __('lk.open_amount') : $feeText }}
                                        </span>
                                    @endif
                                    <span class="lk-method__why" data-lk-method-why aria-live="polite"></span>
                                </span>
                                @if ($bonus > 0)
                                    <span class="lk-method__bonus">+{{ $bonus + 0 }}%</span>
                                @endif
                                <span class="lk-method__check" aria-hidden="true"><x-icon path="sl.bold.check-circle" /></span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    @if (!$hasGateways)
        <p class="lk-methods-empty">{{ __('lk.no_gateways_for_currency') }}</p>
    @endif
</section>
