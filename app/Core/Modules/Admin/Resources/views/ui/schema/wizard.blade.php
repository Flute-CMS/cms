@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // In-page wizard: a header (title, Cancel, step indicator) over one centred column holding the step.
    // The step is `wizard-heading`, body, then a `wizard-footer` as the last child of the step's form.
    // Steps are `[['key' => .., 'label' => .., 'href' => ?, 'error' => ?], ..]`; everything
    // before `current` renders as done (and links back when it has an href).
    // `wide` widens the column for a step that is a grid of choices.
    // `docs` (a docs path, as on page-header) puts a Documentation link beside Cancel.
    // Client behaviour (focus, Esc, inline required check, compact stepper):
    // UI/Resources/assets/admin-wizard.js.
    $id        = $component->getId();
    $title     = (string) $component->getProp('title', '');
    $exitUrl   = (string) $component->getProp('exitUrl', url('/admin'));
    $steps     = array_values((array) $component->getProp('steps', []));
    $current   = (string) $component->getProp('current', '');
    // Sibling screens of the area this wizard lives in (a hub's `page-tabs` list).
    $tabs      = (array) $component->getProp('tabs', []);
    $index     = 0;
    foreach ($steps as $i => $step) {
        if (($step['key'] ?? null) === $current) {
            $index = $i;
        }
    }
    $total = max(1, count($steps));
    // The success screen closes the flow: every step reads as done, no Cancel.
    $finished = false;
    foreach ($component->getChildren() as $child) {
        if ($child->getType() === 'wizard-done') {
            $finished = true;
        }
    }
    $currentLabel = __((string) ($steps[$index]['label'] ?? ''));
    $counter = __('admin.wizard.step_of', ['%current%' => $index + 1, '%total%' => $total]);
@endphp
<div @class(["flute-wizard", "flute-wizard--wide" => (bool) $component->getProp("wide", false), "flute-wizard--hub" => $tabs !== []])
    data-wizard
    data-wizard-counter="{{ $finished ? '' : $counter . ' · ' . $currentLabel }}"
    data-wizard-required="{{ __('admin.wizard.required') }}"
    data-wizard-leave="{{ __('admin.wizard.leave') }}"
    @if($id) data-flute-component="{{ $id }}" @endif>
    @if($tabs !== [])
        {!! $render(\Flute\Admin\UI\Schema\Component::make('page-tabs')->props(['tabs' => $tabs])) !!}
    @endif
    <header class="flute-wizard__head">
        <div class="flute-wizard__top">
            <p class="flute-wizard__title">{{ __($title) }}</p>
            @if($component->getProp('docs'))
                <a class="flute-ui-button flute-ui-button--ghost flute-ui-button--small flute-wizard__docs" href="{{ \Flute\Admin\UI\Onboarding\Docs::url((string) $component->getProp('docs')) }}" target="_blank" rel="noopener noreferrer">
                    <x-icon path="sl.linear.book" /><span class="flute-ui-button__label">{{ __('def.documentation') }}</span>
                </a>
            @endif
            {{-- A hub tab's first step has nothing to cancel: the tabs above are the way out. --}}
            @unless($finished || ($tabs !== [] && $index === 0))
                <a class="flute-ui-button flute-ui-button--ghost flute-ui-button--small flute-wizard__cancel" href="{{ $exitUrl }}" data-wizard-cancel>
                    {{ __('admin.wizard.cancel') }}
                </a>
            @endunless
        </div>
        @if($total > 1)
            <ol class="flute-wizard__steps" aria-label="{{ __($title) }}">
                @foreach($steps as $i => $step)
                    @php
                        $state = ($i < $index || $finished) ? 'done' : ($i === $index ? 'current' : 'todo');
                        if ($state === 'current' && !empty($step['error'])) {
                            $state = 'current is-error';
                        }
                        $href = $state === 'done' && !$finished ? ($step['href'] ?? null) : null;
                    @endphp
                    <li class="flute-wizard__step is-{{ $state }}" @if($i === $index && !$finished) aria-current="step" @endif>
                        @if($href)<a class="flute-wizard__step-link" href="{{ $href }}">@endif
                        <span class="flute-wizard__dot" aria-hidden="true">{{ $state === 'done' ? '' : $i + 1 }}</span>
                        <span class="flute-wizard__label">{{ __((string) ($step['label'] ?? '')) }}</span>
                        @if($href)</a>@endif
                    </li>
                @endforeach
            </ol>
            <p class="flute-wizard__counter">
                {{ $counter }}
                <span>· {{ $currentLabel }}</span>
            </p>
        @endif
    </header>
    <section class="flute-wizard__body">
        @foreach($component->getChildren() as $child)
            {!! $render($child) !!}
        @endforeach
    </section>
</div>
