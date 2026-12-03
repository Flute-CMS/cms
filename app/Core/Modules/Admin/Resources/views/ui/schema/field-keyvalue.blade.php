@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name  = (string) $component->getProp('name', $component->getId());
    $label = $component->getProp('label');
    $help  = $component->getProp('help');
    $value = $component->getProp('value', $component->getProp('default'));
    $pairs = [];
    foreach (is_array($value) ? $value : [] as $k => $v) {
        $pairs[] = ['key' => (string) $k, 'value' => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v];
    }
    for ($i = 0, $spare = (int) $component->getProp('spare', 2); $i < $spare; $i++) {
        $pairs[] = ['key' => '', 'value' => ''];
    }
@endphp
<div class="flute-field flute-field--keyvalue" data-field="{{ $name }}">
    @if($label)
        <span class="flute-field__label">{{ $label }}</span>
    @endif
    <div class="flute-keyvalue">
        @foreach($pairs as $i => $pair)
            <div class="flute-keyvalue__row">
                <input class="flute-field__control" type="text" name="{{ $name }}[{{ $i }}][key]" value="{{ $pair['key'] }}"
                    placeholder="{{ __('admin.keyvalue.key') }}" aria-label="{{ __('admin.keyvalue.key') }}">
                <input class="flute-field__control" type="text" name="{{ $name }}[{{ $i }}][value]" value="{{ $pair['value'] }}"
                    placeholder="{{ __('admin.keyvalue.value') }}" aria-label="{{ __('admin.keyvalue.value') }}">
            </div>
        @endforeach
    </div>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
