@php
    /** @var array<string, mixed> $module normalized + enriched catalogue row */
    $versions = array_values((array) ($module['versions'] ?? []));
    $installed = (string) ($module['installedVersion'] ?? '');
    $description = trim((string) ($module['description'] ?? ''));
    $page = (array) ($module['page'] ?? []);
    $features = (array) ($page['features'] ?? []);
    $engine = array_filter([
        'Flute' => (string) ($page['requires']['flute'] ?? ''),
        'PHP' => (string) ($page['requires']['php'] ?? ''),
    ]);
    $needs = (array) ($page['needs'] ?? []);
    $suggests = (array) ($page['suggests'] ?? []);
    $slides = array_values(array_filter($features, static fn(array $f): bool => ($f['media'] ?? null) !== null));
    $about = trim((string) ($page['about'] ?? ''));
    $news = [];
    if (!empty($module['needsUpdate'])) {
        foreach ($versions as $release) {
            if ($installed !== '' && version_compare((string) ($release['version'] ?? '0'), $installed, '<=')) {
                break;
            }
            $news[] = $release;
        }
    }
@endphp
<div class="mp-product">
    <div class="flute-form-error" data-form-error role="alert" hidden></div>

    @if(($module['state'] ?? '') === 'failed')
        <div class="mp-notice mp-notice--error" role="alert">
            <p class="mp-notice__title">{{ __('admin-marketplace.state.failed') }}</p>
            <p class="mp-notice__text">{{ __('admin-marketplace.messages.install_failed_reason', ['reason' => $module['installError'] ?? '']) }}</p>
        </div>
    @endif

    @if(!empty($module['incompatible']) || !empty($module['installHelp']))
        <div class="mp-notice">
            <p class="mp-notice__title">{{ __('admin-marketplace.ioncube.item_title') }}</p>
            <p class="mp-notice__text">{{ __(!empty($module['ioncubeWorker']) ? 'admin-marketplace.ioncube.worker' : 'admin-marketplace.ioncube.item_text') }}</p>
            <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ \Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException::DOCS_URL }}" target="_blank" rel="noopener noreferrer">
                <x-icon path="sl.linear.square-arrow-right-up" />
                <span class="flute-ui-button__label">{{ __('admin-marketplace.ioncube.install_guide') }}</span>
            </a>
        </div>
    @endif

    @if($slides !== [])
        @include('admin-marketplace::partials.stage', ['slides' => $slides, 'name' => $module['name']])
    @else
        @include('admin-marketplace::partials.gallery', ['images' => (array) ($module['gallery'] ?? $module['images'] ?? []), 'name' => $module['name']])
    @endif

    @if($news !== [])
        <section class="mp-section mp-section--news">
            <h2 class="mp-section__title">{{ __('admin-marketplace.labels.whats_new_since', ['from' => $installed, 'to' => $module['version']]) }}</h2>
            <ol class="mp-changelog">
                @foreach(array_slice($news, 0, 6) as $release)
                    @include('admin-marketplace::partials.release', ['release' => $release, 'installed' => ''])
                @endforeach
            </ol>
        </section>
    @endif

    @if(($page['summary'] ?? '') === '' || $about !== '')
        <section class="mp-section">
            <h2 class="mp-section__title">{{ __('admin-marketplace.labels.about') }}</h2>
            @if($about !== '')
                <p class="mp-about">{{ $about }}</p>
            @elseif($description !== '')
                <div class="mp-prose">{!! markdown()->parse($description) !!}</div>
            @else
                <p class="mp-muted">{{ __('admin-marketplace.messages.no_description') }}</p>
            @endif
        </section>
    @endif

    @if(!empty($module['variants']))
        @include('admin-marketplace::partials.variants', ['variants' => $module['variants']])
    @endif

    @include('admin-marketplace::partials.conditions', ['conditions' => (array) ($page['conditions'] ?? [])])

    @include('admin-marketplace::partials.features', ['features' => $features])

    @if($engine !== [] || $needs !== [])
        <section class="mp-section">
            <h2 class="mp-section__title">{{ __('admin-marketplace.labels.requirements') }}</h2>
            @if($engine !== [])
                <p class="mp-chips">
                    @foreach($engine as $what => $constraint)
                        <span class="mp-chip">{{ $what }} <span class="mp-chip__aside">{{ $constraint }}</span></span>
                    @endforeach
                </p>
            @endif
            @if($needs !== [])
                <h3 class="mp-section__subtitle">{{ __('admin-marketplace.labels.needs_modules') }}</h3>
                @include('admin-marketplace::partials.related', ['items' => $needs])
            @endif
        </section>
    @elseif(!empty($module['requires']))
        <section class="mp-section">
            <h2 class="mp-section__title">{{ __('admin-marketplace.labels.dependencies') }}</h2>
            <p class="mp-chips">
                @foreach($module['requires'] as $requirement)
                    <span class="mp-chip">{{ $requirement }}</span>
                @endforeach
            </p>
        </section>
    @endif

    @if($suggests !== [])
        <section class="mp-section">
            <h2 class="mp-section__title">{{ __('admin-marketplace.labels.works_with') }}</h2>
            @include('admin-marketplace::partials.related', ['items' => $suggests])
        </section>
    @endif

    @include('admin-marketplace::partials.changelog', ['versions' => array_slice($versions, count($news)), 'installed' => $installed])
</div>
@include('admin-marketplace::script')
