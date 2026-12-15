@php
    /** @var string $baseUrl */
    $curl = 'curl -H "Authorization: Bearer <api-key>" \\' . "\n  " . $baseUrl . '/resources';
@endphp
<section class="ak-start" id="api-guide">
    <div class="ak-start__copy">
        <h2 class="ak-start__title">{{ __('admin-apikey.intro.title') }}</h2>
        <p class="ak-start__sub">{{ __('admin-apikey.intro.sub') }}</p>

        <div class="ak-start__links">
            <a
                class="ak-link"
                href="{{ \Flute\Admin\UI\Onboarding\Docs::url('dev/api') }}"
                target="_blank"
                rel="noopener noreferrer"
            >
                <x-icon path="sl.linear.book" />
                {{ __('admin-apikey.intro.docs') }}
            </a>
            <button type="button" class="ak-link" data-flute-copy="{{ $baseUrl }}">
                <x-icon path="sl.linear.copy" />
                {{ __('admin-apikey.intro.copy_base_url') }}
            </button>
        </div>
    </div>

    {{-- A request the operator can paste as-is: mono here is code, not styling. --}}
    <figure class="ak-start__code">
        <figcaption class="ak-start__code-head">
            <span class="ak-start__code-title">{{ __('admin-apikey.intro.example') }}</span>
            <button
                type="button"
                class="ak-start__code-copy"
                data-flute-copy="{{ $curl }}"
                data-tooltip="{{ __('def.copy') }}"
                aria-label="{{ __('def.copy') }}"
            >
                <x-icon path="sl.linear.copy" />
            </button>
        </figcaption>
        <pre><code>{{ $curl }}</code></pre>
    </figure>
</section>
