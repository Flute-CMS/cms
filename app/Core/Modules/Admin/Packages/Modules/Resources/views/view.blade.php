@php
    /** @var \Flute\Core\ModulesManager\ModuleInformation $module */
    /** @var array<string, mixed>|null $market catalogue row, enriched */
    /** @var array{pages: list<string>, other: int} $routes */
    /** @var list<array{label: string, ok: bool, present?: bool, href?: string}> $requirements */
    /** @var array<string, string> $dependents key => title */
    /** @var list<array{title: string, description: string, href: ?string, docs: ?string, done: bool}> $next */
    /** @var string $settings where the module's settings open, '' = none */
    $active = $module->status === \Flute\Core\ModulesManager\ModuleManager::ACTIVE;
    $needsAdaptation = $module->needsAdaptation();
    // Turning the module on brings up the modules it needs that are on this site, so only an active one lacks them.
    // A module that needs adaptation has one notice of its own.
    $missing = $needsAdaptation ? [] : array_values(array_filter($requirements, static fn(array $r): bool => !$r['ok'] && ($active || empty($r['present']))));
    $localUpdate = !$needsAdaptation && !$module->licenceWithheld && $module->installedVersion !== null && $module->installedVersion !== $module->version;
    $description = trim((string) ($market['description'] ?? '')) ?: trim((string) __($module->description));
    $pages = array_values(array_filter($routes['pages'], static fn(string $p): bool => !str_contains($p, '{')));
    $permissions = array_values(array_filter($module->permissions, static fn($p): bool => is_array($p) && !empty($p['name'])));
    $adds = ($active && $settings !== '') || $routes['pages'] !== [] || $permissions !== [];
@endphp
<div class="mp-product">
    <div class="flute-form-error" data-form-error role="alert" hidden></div>

    @if($needsAdaptation)
        <div class="mp-notice">
            <p class="mp-notice__title">{{ __('admin-modules.legacy.status') }}</p>
            <p class="mp-notice__text">{{ __('admin-modules.legacy.notice') }}</p>
        </div>
    @endif

    @if($missing !== [])
        <div class="mp-notice">
            <p class="mp-notice__title">{{ __('admin-modules.view.missing_title') }}</p>
            <p class="mp-notice__text">{{ implode(', ', array_column($missing, 'label')) }}</p>
        </div>
    @endif

    @if($localUpdate)
        <div class="mp-notice">
            <p class="mp-notice__title">{{ __('admin-modules.view.files_title', ['version' => $module->version]) }}</p>
            <p class="mp-notice__text">{{ __('admin-modules.view.files_text', ['version' => $module->installedVersion]) }}</p>
            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-flute-action="updateModule" data-row-id="{{ $module->key }}">
                <x-icon path="sl.linear.refresh-circle" />
                <span class="flute-ui-button__label">{{ __('admin-modules.view.apply_files') }}</span>
            </button>
        </div>
    @endif

    @if($market !== null)
        @include('admin-marketplace::partials.gallery', ['images' => (array) ($market['gallery'] ?? []), 'name' => $module->title()])
    @endif

    <section class="mp-section">
        <h2 class="mp-section__title">{{ __('admin-marketplace.labels.about') }}</h2>
        @if($description !== '')
            <div class="mp-prose">{!! markdown()->parse($description) !!}</div>
        @else
            <p class="mp-muted">{{ __('admin-marketplace.messages.no_description') }}</p>
        @endif
    </section>

    @if($next !== [])
        <section class="mp-section">
            <h2 class="mp-section__title">{{ __('admin-modules.view.next') }}</h2>
            <dl class="mp-lines">
                @foreach($next as $step)
                    <div class="mp-lines__row">
                        <dt>{{ __($step['title']) }}</dt>
                        <dd class="mp-lines__stack">
                            <span>{{ __($step['description']) }}</span>
                            <span class="mp-lines__links">
                                @if($step['done'])
                                    <span class="mp-state mp-state--active">{{ __('admin-modules.view.next_done') }}</span>
                                @else
                                    <span class="mp-state">{{ __('admin-modules.view.next_todo') }}</span>
                                @endif
                                @if($step['href'] !== null && !$step['done'])
                                    <a href="{{ $step['href'] }}">{{ __('admin-modules.view.next_open') }}</a>
                                @endif
                                @if($step['docs'] !== null)
                                    <a href="{{ $step['docs'] }}" target="_blank" rel="noopener noreferrer">{{ __('admin-modules.view.next_docs') }}</a>
                                @endif
                            </span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @include('admin-marketplace::partials.conditions', ['conditions' => (array) ($market['page']['conditions'] ?? [])])

    <section class="mp-section">
        <h2 class="mp-section__title">{{ __('admin-modules.view.adds') }}</h2>
        @if($adds)
            <dl class="mp-lines">
                @if($active && $settings !== '')
                    <div class="mp-lines__row">
                        <dt>{{ __('admin-modules.view.adds_settings') }}</dt>
                        <dd><a href="{{ url($settings) }}">{{ __('admin-modules.view.open_settings') }}</a></dd>
                    </div>
                @endif
                @if($routes['pages'] !== [])
                    <div class="mp-lines__row">
                        <dt>{{ __('admin-modules.view.adds_pages', ['count' => count($routes['pages'])]) }}</dt>
                        <dd>
                            @foreach(array_slice($pages, 0, 6) as $path)
                                <a href="{{ url($path) }}" target="_blank" rel="noopener noreferrer">{{ $path }}</a>
                            @endforeach
                            @if(count($routes['pages']) > min(6, count($pages)))
                                <span>{{ __('admin-modules.view.adds_more', ['count' => count($routes['pages']) - min(6, count($pages))]) }}</span>
                            @endif
                        </dd>
                    </div>
                @endif
                @if($permissions !== [])
                    <div class="mp-lines__row">
                        <dt>{{ __('admin-modules.view.adds_permissions', ['count' => count($permissions)]) }}</dt>
                        <dd class="mp-lines__stack">
                            @foreach($permissions as $permission)
                                <span>{{ !empty($permission['desc']) && __((string) $permission['desc']) !== $permission['desc'] ? __((string) $permission['desc']) : $permission['name'] }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endif
            </dl>
        @else
            <p class="mp-muted">{{ __('admin-modules.view.adds_nothing') }}</p>
        @endif
    </section>

    @if($requirements !== [] || $dependents !== [])
        <section class="mp-section">
            <h2 class="mp-section__title">{{ __('admin-modules.view.links') }}</h2>
            <dl class="mp-lines">
                @if($requirements !== [])
                    <div class="mp-lines__row">
                        <dt>{{ __('admin-modules.view.needs') }}</dt>
                        <dd class="mp-chips">
                            @foreach($requirements as $requirement)
                                @if(!empty($requirement['href']))
                                    <a class="mp-state mp-state--{{ $requirement['ok'] ? 'active' : 'update' }}" href="{{ $requirement['href'] }}">{{ $requirement['label'] }}</a>
                                @else
                                    <span class="mp-state mp-state--{{ $requirement['ok'] ? 'active' : 'update' }}">{{ $requirement['label'] }}</span>
                                @endif
                            @endforeach
                        </dd>
                    </div>
                @endif
                @if($dependents !== [])
                    <div class="mp-lines__row">
                        <dt>{{ __('admin-modules.view.needed_by') }}</dt>
                        <dd>
                            @foreach($dependents as $dependentKey => $dependent)
                                <a href="{{ url('/admin/modules/' . rawurlencode($dependentKey)) }}">{{ $dependent }}</a>
                            @endforeach
                        </dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif

    @if($market !== null)
        @include('admin-marketplace::partials.changelog', ['versions' => (array) ($market['versions'] ?? []), 'installed' => (string) ($module->installedVersion ?? $module->version)])
    @endif
</div>
@include('admin-marketplace::script')
