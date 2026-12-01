@php
    /** @var list<array<string, mixed>> $versions newest first */
    $installed = (string) ($installed ?? '');
    $shown = array_slice($versions, 0, 4);
    $rest = array_slice($versions, 4);
@endphp
@if($versions !== [])
    <section class="mp-section">
        <h2 class="mp-section__title">{{ __('admin-marketplace.labels.version_history') }}</h2>
        <ol class="mp-changelog">
            @foreach($shown as $release)
                @include('admin-marketplace::partials.release', ['release' => $release, 'installed' => $installed])
            @endforeach
        </ol>
        @if($rest !== [])
            <details class="mp-changelog__more">
                <summary>{{ __('admin-marketplace.labels.all_versions', ['count' => count($versions)]) }}</summary>
                <ol class="mp-changelog">
                    @foreach($rest as $release)
                        @include('admin-marketplace::partials.release', ['release' => $release, 'installed' => $installed])
                    @endforeach
                </ol>
            </details>
        @endif
    </section>
@endif
