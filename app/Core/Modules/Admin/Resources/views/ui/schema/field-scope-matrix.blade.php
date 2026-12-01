@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name   = (string) $component->getProp('name', $component->getId());
    $label  = $component->getProp('label');
    $help   = $component->getProp('help');
    $groups = (array) $component->getProp('groups', []);
    $state  = (array) $component->getProp('state', []);

    $accessLabels = [
        'none'  => __('admin-apikey.scopes.access.none'),
        'read'  => __('admin-apikey.scopes.access.read'),
        'write' => __('admin-apikey.scopes.access.write'),
    ];
@endphp
<div class="flute-field flute-field--scopes scope-matrix" data-field="{{ $name }}">
    @if($label)
        <div class="flute-field__label scope-matrix__title">{{ $label }}</div>
    @endif
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif

    @if($groups === [])
        <div class="scope-matrix__empty">{{ __('admin-apikey.scopes.empty') }}</div>
    @else
        <div class="scope-matrix__groups">
            @foreach($groups as $group)
                @php $folded = !empty($group['collapsed']); @endphp
                <{{ $folded ? 'details' : 'section' }} class="scope-group">
                    <{{ $folded ? 'summary' : 'header' }} class="scope-group__head">
                        <span class="scope-group__title">{{ $group['title'] }}</span>
                        @if($folded)
                            <x-icon path="sl.linear.alt-arrow-down" class="scope-group__chevron" />
                        @endif
                    </{{ $folded ? 'summary' : 'header' }}>

                    <div class="scope-group__rows">
                        @foreach($group['items'] as $item)
                            @php
                                $res = $item['resource'];
                                $cur = $state[$res] ?? 'none';
                                $options = ['none' => ['label' => $accessLabels['none']]];
                                if ($item['can_read'] ?? true) {
                                    $options['read'] = ['label' => $accessLabels['read']];
                                }
                                if ($item['can_write']) {
                                    $options['write'] = ['label' => $accessLabels['write']];
                                }
                            @endphp
                            <div class="scope-row">
                                <span class="scope-row__title" title="{{ $res }}">{{ $item['title'] }}</span>
                                <x-fields.buttongroup
                                    :name="'scope_state[' . $res . ']'"
                                    :id="'scope-' . $name . '-' . $res"
                                    :options="$options"
                                    :value="$cur"
                                    size="small"
                                    color="primary" />
                            </div>
                        @endforeach
                    </div>
                </{{ $folded ? 'details' : 'section' }}>
            @endforeach
        </div>
    @endif

    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
