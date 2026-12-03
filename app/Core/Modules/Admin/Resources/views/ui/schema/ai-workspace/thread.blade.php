        <div class="flute-aip__thread" data-ai-conv>
            <div class="flute-aip__hero">
                <h2 class="flute-aip__brand">
                    <x-bot-avatar size="56" />
                    <span>{{ __('admin.shell.ai.title') }}</span>
                </h2>
                <p class="flute-aip__hello"><span data-ai-greet></span> {{ __('admin.shell.ai.lead') }}</p>
            </div>
            {{-- The stick-to-bottom observer watches this element's height. --}}
            <div class="flute-ai-log" role="log" data-ai-log></div>
        </div>
