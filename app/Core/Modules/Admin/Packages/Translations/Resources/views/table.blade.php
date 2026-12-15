@php
    /** @var list<array{key: string, group: string, groupUrl: ?string, label: string, detail: ?string, map: array<string, string>, format: string, inline: bool, url: ?string, surface: ?string, record: ?string, missing: bool, wrong: list<string>, guess: array<string, string>}> $rows */
    /** @var list<string> $columns on screen, the read-only $source first; every other language of a row stays in the form, hidden */
    $default = $locales[0];
    $lang = static fn(string $code): string => __('langs.' . $code);
    $plain = static fn(string $text, int $limit = 160): string => \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags($text))), $limit);
    $groups = [];
    foreach ($rows as $row) {
        $groups[$row['group']][] = $row;
    }
    $qs = request()->getQueryString();
    $pageHref = static function (int $to): string {
        $q = request()->query->all();
        $q['translations_page'] = $to;

        return url(request()->getPathInfo()) . '?' . http_build_query($q);
    };
    $names = [];
    foreach ($locales as $l) {
        $names[$l] = ['name' => $lang($l), 'flag' => \Flute\Core\Localization\LocaleText::flag($l)];
    }
    // The notice explains a whole column in the wrong language: no dot in every cell then.
    $dots = !$stray;
@endphp
<div class="flute-i18n" data-i18n-table data-scope="{{ $scope }}" data-default="{{ $default }}" data-source="{{ $source }}" data-locales="{{ implode(',', $locales) }}"
    data-columns="{{ implode(',', $columns) }}" data-endpoint="{{ url('/admin/ai/translate') }}"
    data-langs="{{ json_encode($names, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
    data-text="{{ json_encode([
        'progress' => __('admin-translations.ai.progress'),
        'working' => __('admin-translations.ai.working'),
        'overwrite' => __('admin-translations.ai.overwrite'),
        'stopped' => __('admin-translations.ai.stopped'),
        'done' => __('admin.i18n.ai_done'),
        'none' => __('admin.i18n.ai_none'),
        'rejected' => __('admin.i18n.ai_rejected'),
        'failed' => __('admin.i18n.ai_failed'),
        'ai' => __('admin-translations.state.ai'),
        'changed' => __('admin-translations.state.changed'),
        'movedAll' => __('admin-translations.stray.done'),
        'close' => __('def.close'),
    ], JSON_UNESCAPED_UNICODE) }}">
    <input type="hidden" name="_back" value="{{ request()->getPathInfo() . ($qs ? '?' . $qs : '') }}">

    @if($stray && $stray['locale'] !== $default)
        <div class="flute-i18n__stray" data-i18n-stray>
            <p>{{ __('admin-translations.stray.text', [':lang' => $lang($stray['locale']), ':default' => $lang($default)]) }}</p>
            <button type="button" class="flute-ui-button flute-ui-button--secondary" data-i18n-move="{{ $stray['locale'] }}">
                {{ __('admin-translations.stray.move', [':lang' => $lang($stray['locale'])]) }}
            </button>
            @if(user()->can('admin.system'))
                <a class="flute-ui-button flute-ui-button--ghost" href="{{ url('/admin/main-settings#localization') }}">{{ __('admin-translations.stray.default', [':lang' => $lang($stray['locale'])]) }}</a>
            @endif
        </div>
    @endif

    @if($rows === [])
        <p class="flute-i18n__empty">{{ $query !== '' ? __('admin-translations.empty.search', [':query' => $query]) : __('admin-translations.empty.' . ($state === '' ? 'all' : $state)) }}</p>
    @else
        <table class="flute-i18n__grid">
            <thead>
                <tr>
                    <th scope="col" class="flute-i18n__corner">{{ __($scope === 'interface' ? 'admin-translations.columns.key' : 'admin-translations.columns.text') }}</th>
                    @foreach($columns as $locale)
                        <th scope="col" data-locale="{{ $locale }}">
                            <span class="flute-i18n__head">@include('admin::ui.schema.partials.flag', ['locale' => $locale]){{ $lang($locale) }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            @foreach($groups as $group => $groupRows)
                <tbody>
                    <tr class="flute-i18n__group">
                        <th colspan="{{ count($columns) + 1 }}" scope="colgroup">
                            {{ $group }}<span>· {{ count($groupRows) }}</span>
                            @if($groupRows[0]['groupUrl'])
                                <span>·</span><a href="{{ $groupRows[0]['groupUrl'] }}">{{ __('admin-translations.open') }}</a>
                            @endif
                        </th>
                    </tr>
                    @foreach($groupRows as $i => $row)
                        @php
                            $prev = $groupRows[$i - 1] ?? null;
                            $cont = $prev !== null && $row['record'] !== null && $prev['record'] === $row['record'] && $prev['surface'] === $row['surface'];
                            $open = $row['surface'] !== null && $row['record'] !== null
                                ? 'data-flute-surface-open="' . e($row['surface']) . '" data-row-id="' . e($row['record']) . '" data-surface-params=\'{"type":"modal"}\''
                                : '';
                            $full = $row['label'] . ($row['detail'] ? ' · ' . mb_strtolower($row['detail']) : '');
                            $name = $row['label'];
                            $detail = $row['detail'] ? mb_strtolower($row['detail']) : null;
                            // A record named by this very text would repeat the source column: its field name stands in.
                            if ($detail !== null && in_array($name, array_map(static fn(string $v): string => mb_strimwidth(strip_tags($v), 0, 60, '…'), $row['map']), true)) {
                                $name = \Illuminate\Support\Str::ucfirst($detail);
                                $detail = null;
                            }
                        @endphp
                        <tr data-i18n-row="{{ $row['key'] }}" data-format="{{ $row['format'] }}" @class(['is-cont' => $cont])>
                            <th scope="row" title="{{ $full }}">
                                <span class="flute-i18n__label">
                                    @if($cont)
                                        <span class="flute-i18n__name"></span>
                                    @elseif($open !== '')
                                        <button type="button" class="flute-i18n__name" {!! $open !!}>{{ $name }}</button>
                                    @elseif($row['url'])
                                        <a class="flute-i18n__name" href="{{ $row['url'] }}">{{ $name }}</a>
                                    @else
                                        <span class="flute-i18n__name">{{ $name }}</span>
                                    @endif
                                    @if($detail)<span class="flute-i18n__field">{{ $detail }}</span>@endif
                                </span>
                                @if($wide && $row['inline'])
                                    {{-- Off-screen languages stay in the form for AI and the "all languages" dialog. --}}
                                    @foreach(array_diff($locales, $columns) as $locale)
                                        @php $value = $row['map'][$locale] ?? ''; @endphp
                                        <div data-locale="{{ $locale }}" hidden @if($value === '') data-empty @endif @if(in_array($locale, $row['wrong'], true)) data-wrong @endif @isset($row['guess'][$locale]) data-guess="{{ $row['guess'][$locale] }}" @endisset>
                                            <span data-i18n-state></span>
                                            <textarea name="t[{{ $row['key'] }}][{{ $locale }}]" aria-label="{{ $row['label'] }} — {{ $lang($locale) }}">{{ $value }}</textarea>
                                        </div>
                                    @endforeach
                                @endif
                            </th>
                            @foreach($columns as $locale)
                                @php
                                    $value = $row['map'][$locale] ?? '';
                                    $wrong = in_array($locale, $row['wrong'], true);
                                    $isSource = $locale === $source;
                                @endphp
                                <td data-locale="{{ $locale }}" @class(['is-source' => $isSource]) @if($value === '') data-empty @endif @if($wrong) data-wrong @endif @isset($row['guess'][$locale]) data-guess="{{ $row['guess'][$locale] }}" @endisset>
                                    <span class="flute-i18n__dot" data-i18n-state @if($wrong && $dots && !$isSource) data-kind="wrong" data-tooltip="{{ __('admin-translations.state.wrong_long', [':lang' => $lang($locale)]) }}" @endif></span>
                                    @if($row['inline'] && !$isSource)
                                        <textarea @class(['flute-i18n__text', 'has-actions' => $aiReady || $wide, 'has-two' => $aiReady && $wide]) name="t[{{ $row['key'] }}][{{ $locale }}]" rows="1" aria-label="{{ $full }} — {{ $lang($locale) }}"
                                            placeholder="{{ __('admin-translations.placeholder', [':lang' => $lang($locale)]) }}">{{ $value }}</textarea>
                                        @if($aiReady || $wide)
                                            <span class="flute-i18n__actions">
                                                @if($aiReady)
                                                    <button type="button" data-i18n-one aria-label="{{ __('admin-translations.ai.one_long') }}" data-tooltip="{{ __('admin-translations.ai.one_long') }}"><x-icon path="flute.ai" /></button>
                                                @endif
                                                @if($wide)
                                                    <button type="button" data-i18n-all aria-label="{{ __('admin-translations.all_languages') }}" data-tooltip="{{ __('admin-translations.all_languages') }}"><x-icon path="sl.linear.global" /></button>
                                                @endif
                                            </span>
                                        @endif
                                    @elseif($row['inline'])
                                        {{-- Source: read-only text; the field keeps it in the form (AI and "Move" write to it). --}}
                                        <textarea name="t[{{ $row['key'] }}][{{ $locale }}]" hidden aria-hidden="true" tabindex="-1">{{ $value }}</textarea>
                                        <span class="flute-i18n__src" data-preview>{{ $value === '' ? '—' : $plain($value, 400) }}</span>
                                    @else
                                        {{-- Rich text: edited in its own form; posted only once AI fills it. --}}
                                        <input type="hidden" name="t[{{ $row['key'] }}][{{ $locale }}]" value="{{ $value }}" data-rich @disabled($value !== '')>
                                        @if($open !== '')
                                            <button type="button" class="flute-i18n__preview" data-preview {!! $open !!}>{{ $value === '' ? '—' : $plain($value) }}</button>
                                        @else
                                            <a class="flute-i18n__preview" data-preview href="{{ $row['url'] }}">{{ $value === '' ? '—' : $plain($value) }}</a>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>

        @if($pages > 1)
            <nav class="flute-i18n__pager" aria-label="{{ __('admin-translations.title') }}">
                <span>{{ __('admin-translations.pager', [':from' => ($page - 1) * $perPage + 1, ':to' => min($total, $page * $perPage), ':total' => $total]) }}</span>
                @if($page > 1)
                    <a class="flute-ui-button flute-ui-button--ghost" href="{{ $pageHref($page - 1) }}" aria-label="{{ __('admin-translations.prev') }}"><x-icon path="sl.linear.alt-arrow-left" /></a>
                @endif
                @if($page < $pages)
                    <a class="flute-ui-button flute-ui-button--ghost" href="{{ $pageHref($page + 1) }}" aria-label="{{ __('admin-translations.next') }}"><x-icon path="sl.linear.alt-arrow-right" /></a>
                @endif
            </nav>
        @endif
    @endif

    @if($wide)
        <dialog class="flute-i18n__dialog" data-i18n-dialog aria-labelledby="flute-i18n-dialog-title">
            <header>
                <h2 id="flute-i18n-dialog-title" data-i18n-dialog-title></h2>
                <button type="button" class="flute-ui-button flute-ui-button--ghost" data-i18n-dialog-close aria-label="{{ __('def.close') }}"><x-icon path="sl.linear.close-circle" /></button>
            </header>
            <div class="flute-i18n__dialog-body" data-i18n-dialog-body></div>
        </dialog>
    @endif
</div>
@include('admin-translations::scripts')
