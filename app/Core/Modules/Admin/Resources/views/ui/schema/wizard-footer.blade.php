@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // Back / primary row at the end of a wizard step, sticky to the bottom of
    // the viewport while the step is taller than it. Put it as the LAST child
    // of the step's Form so the primary submits that form (busy spinner while
    // the step posts); a step without a form gives the primary an `href`.
    // `label` is the step's verb ("Далее", "Проверить", "Подключить").
    // `secondary` is an optional quiet link (["label" => .., "href" => ..]) or a second way to
    // send the step (["label" => .., "submit" => "<field>"]): the form posts with <field>=1.
    $back      = $component->getProp('back');
    $label     = (string) $component->getProp('label', 'admin.wizard.continue');
    $href      = $component->getProp('href');
    $secondary = $component->getProp('secondary');
    $data      = (array) $component->getProp('data', []);
    $hidePrimary = (bool) $component->getProp('hidePrimary', false);
@endphp
<div class="flute-wizard-footer" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @if(is_string($back) && $back !== '')
        <a class="flute-ui-button flute-ui-button--ghost flute-wizard-footer__back" href="{{ $back }}">
            <x-icon path="sl.linear.arrow-left" />
            <span>{{ __('admin.wizard.back') }}</span>
        </a>
    @else
        <span></span>
    @endif
    <div class="flute-wizard-footer__end">
        @if(is_array($secondary) && !empty($secondary['submit']))
            <button type="submit" class="flute-ui-button flute-ui-button--ghost" name="{{ $secondary['submit'] }}" value="1">
                <span>{{ __((string) ($secondary['label'] ?? '')) }}</span>
            </button>
        @elseif(is_array($secondary) && !empty($secondary['href']))
            <a class="flute-ui-button flute-ui-button--ghost" href="{{ $secondary['href'] }}">
                <span>{{ __((string) ($secondary['label'] ?? '')) }}</span>
            </a>
        @endif
        @unless($hidePrimary)
            @if(is_string($href) && $href !== '')
                <a class="flute-ui-button flute-ui-button--primary" href="{{ $href }}"
                    @foreach($data as $attr => $value) data-{{ $attr }}="{{ $value }}" @endforeach>
                    <span>{{ __($label) }}</span>
                </a>
            @else
                <button type="submit" class="flute-ui-button flute-ui-button--primary">
                    <span>{{ __($label) }}</span>
                </button>
            @endif
        @endunless
    </div>
</div>
