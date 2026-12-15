@php
    $aiGenerators = ai()->assistant()
        ? app(\Flute\Core\Ai\Generators\AiGenerators::class)->forScreen((string) $screen, static fn (string $p): bool => (bool) user()->can($p))
        : [];
    $aiOffer = ai()->offer();
@endphp
@if($aiGenerators !== [])
    <details class="flute-more flute-ai-generate" data-ai-generate-menu>
        <summary class="flute-ui-button flute-ui-button--secondary">
            <x-icon path="flute.ai" /><span class="flute-ui-button__label">{{ __('admin.shell.ai.generate.button') }}</span>
        </summary>
        <div class="flute-more__menu" role="menu" popover="manual">
            @if($aiOffer !== null)
                <p class="flute-ai-generate__lead">{{ $aiOffer->text() }}</p>
            @endif
            @foreach($aiGenerators as $gen)
                @if($aiOffer === null)
                    <button type="button" role="menuitem"
                        data-ai-generate="{{ json_encode(['id' => $gen->id, 'label' => __($gen->label), 'text' => __($gen->prompt)], JSON_UNESCAPED_UNICODE) }}">
                        {{ __($gen->label) }}
                    </button>
                @else
                    {{-- Without a working assistant the same item leads to the step that brings it. --}}
                    @include('admin::ui.schema.partials.ai-offer-link', ['offer' => $aiOffer, 'linkRole' => 'menuitem', 'linkLabel' => __($gen->label)])
                @endif
            @endforeach
            @if($aiOffer !== null)
                <hr>
                @include('admin::ui.schema.partials.ai-offer-link', ['offer' => $aiOffer, 'linkRole' => 'menuitem', 'linkClass' => 'flute-ai-generate__offer'])
            @endif
        </div>
    </details>
@endif
