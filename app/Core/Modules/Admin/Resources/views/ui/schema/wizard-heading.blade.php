@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // Step heading: the first child of every wizard step. `title` names the
    // step's one question or statement, `lead` says why / where to find the
    // answer. The h1 takes focus on step change (admin-wizard.js).
    $title = (string) $component->getProp('title', '');
    $lead  = (string) $component->getProp('lead', '');
    $docs  = (string) $component->getProp('docs', '');
@endphp
<div class="flute-wizard-heading" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    <h1 tabindex="-1" data-wizard-heading>{{ __($title) }}</h1>
    @if($lead !== '')
        <p>{{ __($lead) }}</p>
    @endif
    @if($docs !== '')
        <a class="flute-wizard-heading__docs" href="{{ \Flute\Admin\UI\Onboarding\Docs::url($docs) }}" target="_blank" rel="noopener noreferrer">
            <x-icon path="sl.linear.book" /><span>{{ __('def.documentation') }}</span>
        </a>
    @endif
</div>
