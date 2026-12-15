@php
    /** @var array<string,mixed>|null $boss */
    /** @var array<int,array{key:string,label:string,entries:array}> $groups */
    /** @var array<int,array{key:string,label:string}> $presets */
    /** @var array{lastOwner?: bool} $flags */
    $bossOn = $boss !== null && !empty($boss['granted']);
    // The only full-access role cannot switch it off — that would lock every admin out.
    $bossPinned = $bossOn && !empty($flags['lastOwner']);
@endphp
{{-- Sentinel: an empty permission set still posts, so "clear all" saves. --}}
<input type="hidden" name="permissions__present" value="1">

<div class="flute-perms {{ $bossOn ? 'is-boss' : '' }}" data-perms
     data-implied-format="{{ __('admin-roles.editor.implied_by', ['name' => '%name%']) }}"
     data-count-format="{{ __('admin-roles.editor.group_count', ['granted' => '%granted%', 'total' => '%total%']) }}">

    @if($boss !== null)
        <label class="flute-perm flute-perm--boss {{ empty($boss['canGrant']) || $bossPinned ? 'is-locked' : '' }}">
            <span class="flute-perm__text">
                <span class="flute-perm__name">
                    {{ __('admin-roles.editor.boss.title') }}
                    <span class="flute-perm__flag" data-tooltip="{{ __('admin-roles.editor.sensitive_hint') }}">
                        <x-icon path="sl.linear.danger-triangle" />{{ __('admin-roles.editor.sensitive') }}
                    </span>
                </span>
                <span class="flute-perm__desc">
                    {{ __($bossPinned ? 'admin-roles.protect.last_owner' : 'admin-roles.editor.boss.desc') }}
                </span>
            </span>
            <span class="flute-field flute-field--switch flute-perm__switch">
                <span class="flute-field__switch">
                    <input
                        class="flute-field__control flute-field__control--switch"
                        type="checkbox"
                        name="permissions[]"
                        value="{{ $boss['name'] }}"
                        data-perm-boss
                        @if(!$bossOn && ($members['total'] ?? 0) > 0)
                            data-grant-confirm="{{ __('admin-roles.editor.boss.confirm', ['count' => $members['total']]) }}"
                            data-grant-confirm-ok="{{ __('admin-roles.editor.boss.confirm_ok') }}"
                        @endif
                        aria-label="{{ __('admin-roles.editor.boss.title') }}"
                        @checked($bossOn)
                        @disabled(empty($boss['canGrant']) || $bossPinned)
                    >
                </span>
            </span>
            @if($bossPinned)
                <input type="hidden" name="permissions[]" value="{{ $boss['name'] }}">
            @endif
        </label>
        <p class="flute-perms__boss-note">{{ __('admin-roles.editor.boss.hidden') }}</p>
    @endif

    <div class="flute-perms__catalog" data-perms-catalog @if($bossOn) inert @endif>
        <div class="flute-perms__toolbar">
            <label class="flute-roles-search flute-perms__search">
                <x-icon path="sl.linear.magnifer" />
                <input
                    type="search"
                    data-perms-search
                    placeholder="{{ __('admin-roles.editor.search_permissions') }}"
                    aria-label="{{ __('admin-roles.editor.search_permissions') }}"
                    autocomplete="off"
                >
            </label>

            @if(!empty($presets))
                <details class="flute-perms__presets" data-perms-presets>
                    <summary class="flute-ui-button flute-ui-button--secondary flute-ui-button--small">
                        <x-icon path="sl.linear.magic-stick-3" />
                        <span>{{ __('admin-roles.editor.presets_apply') }}</span>
                    </summary>
                    <div class="flute-perms__presets-menu" role="menu">
                        @foreach($presets as $preset)
                            <button type="button" role="menuitem" data-roles-preset="{{ $preset['key'] }}">
                                <span>{{ $preset['label'] }}</span>
                                <small>{{ __('admin-roles.editor.preset_hint.' . $preset['key']) }}</small>
                            </button>
                        @endforeach
                    </div>
                </details>
            @endif

            <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" data-perms-clear>
                <x-icon path="sl.linear.broom" />
                <span>{{ __('admin-roles.editor.clear') }}</span>
            </button>
        </div>

        @foreach($groups as $group)
            <section class="flute-perms__group" data-perm-group="{{ $group['key'] }}">
                <header class="flute-perms__group-head">
                    <h3>{{ $group['label'] }}</h3>
                    <span class="flute-perms__count" data-group-count></span>
                    <span class="flute-perms__group-actions">
                        <button type="button" data-group-set="on">{{ __('admin-roles.editor.select_all') }}</button>
                        <button type="button" data-group-set="off">{{ __('admin-roles.editor.select_none') }}</button>
                    </span>
                </header>
                @foreach($group['entries'] as $entry)
                    @include('admin-roles::editor.perm-row', ['entry' => $entry])
                @endforeach
            </section>
        @endforeach

        <p class="flute-perms__empty" data-perms-empty hidden>{{ __('admin-roles.editor.search_empty') }}</p>
    </div>
</div>
