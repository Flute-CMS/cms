@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $presets = (array) $component->getProp('presets', []);
    $groups  = [];
    foreach ($presets as $i => $p) {
        $groups[$p['group'] ?? 'Other'][] = $p + ['_i' => $i];
    }
    $methods = [
        'GET'    => ['label' => 'GET'],
        'POST'   => ['label' => 'POST'],
        'PATCH'  => ['label' => 'PATCH'],
        'DELETE' => ['label' => 'DELETE'],
    ];
@endphp
@at('Core/Modules/Admin/Packages/ApiKey/Resources/assets/js/api-keys.js')
<details class="api-pg" data-api-playground>
    <summary class="api-pg__summary">
        <span class="api-pg__summary-main">
            <x-icon path="sl.linear.programming" />
            <span class="api-pg__summary-title">{{ __('admin-apikey.playground.title') }}</span>
        </span>
        <span class="api-pg__summary-hint">{{ __('admin-apikey.playground.subtitle') }}</span>
    </summary>

    <div class="api-pg__body">
        <div class="flute-field">
            <label class="flute-field__label" for="api-pg-key">{{ __('admin-apikey.playground.key') }}</label>
            <input type="password" id="api-pg-key" class="flute-field__control" data-pg-key autocomplete="off" spellcheck="false"
                   placeholder="{{ __('admin-apikey.playground.key_placeholder') }}">
            <small class="flute-field__help">{{ __('admin-apikey.playground.key_help') }}</small>
            <p class="flute-field__error" data-pg-key-error hidden>{{ __('admin-apikey.playground.key_required') }}</p>
        </div>

        <div class="api-pg__request">
            <select class="flute-field__control select__field api-pg__preset" data-pg-preset
                    aria-label="{{ __('admin-apikey.playground.presets') }}"
                    data-select data-mode="static" data-searchable="auto" data-allow-empty="true">
                <option value="">{{ __('admin-apikey.playground.presets') }}…</option>
                @foreach($groups as $groupName => $items)
                    <optgroup label="{{ $groupName }}">
                        @foreach($items as $p)
                            <option value="{{ $p['_i'] }}"
                                    data-method="{{ $p['method'] }}"
                                    data-path="{{ $p['path'] }}"
                                    @isset($p['body']) data-body="{{ $p['body'] }}" @endisset>
                                {{ $p['method'] }} · {{ $p['label'] }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>

        <div class="api-pg__request">
            <div class="api-pg__method" data-pg-method>
                <x-fields.buttongroup name="pg-method" :options="$methods" value="GET" size="small" color="primary" />
            </div>
            <input type="text" class="flute-field__control api-pg__path" data-pg-path value="/api/v1" spellcheck="false"
                   aria-label="{{ __('admin-apikey.playground.path') }}">
            <button type="button" class="flute-ui-button flute-ui-button--primary api-pg__send" data-pg-send
                    aria-label="{{ __('admin-apikey.playground.send') }}">
                <x-icon path="sl.linear.plain-2" />
                <span class="flute-ui-button__label">{{ __('admin-apikey.playground.send') }}</span>
            </button>
        </div>

        <div class="flute-field api-pg__body-field" data-pg-body-row hidden>
            <label class="flute-field__label">{{ __('admin-apikey.playground.body') }}</label>
            <div class="api-pg__fields" data-pg-fields></div>
            <template data-pg-field-tpl>
                <div class="api-pg__field-row">
                    <input type="text" class="flute-field__control" data-pg-k spellcheck="false"
                           placeholder="{{ __('admin.keyvalue.key') }}" aria-label="{{ __('admin.keyvalue.key') }}">
                    <input type="text" class="flute-field__control" data-pg-v spellcheck="false"
                           placeholder="{{ __('admin.keyvalue.value') }}" aria-label="{{ __('admin.keyvalue.value') }}">
                    <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" data-pg-remove
                            aria-label="{{ __('admin-apikey.playground.remove_field') }}">
                        <x-icon path="sl.linear.trash-bin-minimalistic" />
                    </button>
                </div>
            </template>
            <div class="api-pg__fields-foot">
                <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-pg-add>
                    <x-icon path="sl.linear.add-circle" />
                    <span class="flute-ui-button__label">{{ __('admin-apikey.playground.add_field') }}</span>
                </button>
                <small class="flute-field__help">{{ __('admin-apikey.playground.body_help') }}</small>
            </div>
        </div>

        <div class="api-pg__response" data-pg-response hidden>
            <div class="api-pg__status">
                <span class="api-pg__status-badge" data-pg-status>—</span>
                <span class="api-pg__status-time" data-pg-time></span>
            </div>
            <pre class="api-pg__out"><code data-pg-out></code></pre>
        </div>
    </div>
</details>
