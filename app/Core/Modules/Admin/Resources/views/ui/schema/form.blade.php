@php
    /** @var \Flute\Admin\UI\Form\Form $component */
    /** @var callable $render */
    $id          = $component->getId() ?? '';
    $action      = $component->getProp('action');
    $method      = strtolower((string) $component->getProp('method', 'post'));
    $dirtyGuard  = (bool) $component->getProp('dirtyGuard', true);
    $hash        = method_exists($component, 'snapshot') ? $component->snapshot() : '';
    $spoof       = in_array($method, ['post', 'get'], true) ? null : strtoupper($method);
    $httpMethod  = $spoof ? 'post' : $method;
@endphp
<form
    class="flute-form"
    data-flute-form="{{ $id }}"
    @if($id !== '') data-flute-component="{{ $id }}" @endif
    @if($dirtyGuard) data-dirty-guard @endif
    @if($component->getProp('creating')) data-creating @endif
    data-initial-hash="{{ $hash }}"
    novalidate
    data-msg-required="{{ __('validator.required') }}"
    data-msg-invalid="{{ __('validator.invalid') }}"
    data-msg-url="{{ __('validator.type_url') }}"
    data-msg-email="{{ __('validator.type_email') }}"
    data-msg-min="{{ __('validator.at_least') }}"
    data-msg-max="{{ __('validator.at_most') }}"
    method="{{ $httpMethod }}"
    @if($action) action="{{ $action }}" @endif
>
    <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
    <input type="hidden" name="_form" value="{{ $id }}">
    @if($spoof)
        <input type="hidden" name="_method" value="{{ $spoof }}">
    @endif

    <div class="flute-form-error" data-form-error role="alert" hidden></div>

    @if(method_exists($component, 'hasTranslatable') && $component->hasTranslatable() && \Flute\Core\Localization\LocaleText::isMultilingual())
        @include('admin::ui.schema.partials.i18n-bar')
    @endif

    @foreach($component->getChildren() as $child)
        @php $lockField = method_exists($child, 'getProp') ? $child->getProp('lockField') : null; @endphp
        @if($lockField)
            @php $lockValue = $child->getProp('lockValue'); $lockHint = (string) $child->getProp('lockHint', ''); @endphp
            <div class="flute-lock" data-flute-lock="{{ $lockField }}" @if($lockValue !== null) data-flute-lock-value="{{ $lockValue }}" @endif>
                <div class="flute-lock__field">{!! $render($child) !!}</div>
                @if($lockHint !== '')
                    <p class="flute-lock__hint" hidden><x-icon path="sl.linear.info-circle" class="flute-lock__hint-icon" /><span>{!! __($lockHint) !!}</span></p>
                @endif
            </div>
        @else
            {!! $render($child) !!}
        @endif
    @endforeach
</form>
