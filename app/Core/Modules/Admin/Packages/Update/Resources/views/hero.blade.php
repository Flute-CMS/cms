@php
    /**
     * Carries its own fragment id: update.js re-fetches it while an update runs.
     *
     * @var string $state
     * @var bool $poll
     */
    $shaded = in_array($state, ['download', 'engine', 'runner'], true);
@endphp
<section
    class="up-hero up-hero--{{ $state }}"
    data-flute-component="update-hero"
    data-update-hero
    data-state="{{ $state }}"
    data-update-package-status="{{ $packageStatus ?? '' }}"
    @if($poll) data-update-poll="{{ $pollMs ?? 3000 }}" @endif
    @if($state === 'nokey') data-platform-key-lock @endif
    aria-live="polite"
>
    @if($shaded)
        {{-- Paper shader (update.js → FluteShader); the flat tint is what shows without WebGL2. --}}
        <div class="up-hero__shade" data-update-shade aria-hidden="true"></div>
    @endif
    <div class="up-hero__body">
        @switch($state)
            @case('download')
                @include('admin-update::hero.download')
                @break
            @case('engine')
                @include('admin-update::hero.engine')
                @break
            @case('runner')
                @include('admin-update::hero.runner')
                @break
            @case('nokey')
                @include('admin-update::hero.nokey')
                @break
            @default
                @include('admin-update::hero.status')
        @endswitch
    </div>
</section>
