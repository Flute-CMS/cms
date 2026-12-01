@php
    try {
        $licenceStore = app(\Flute\Core\Platform\Storage\PlatformInstallationStore::class);
        // Without a live key every encoded module is off and the key banner already says why.
        $licenceOff = (bool) $shellCan('admin.boss') && $licenceStore->isActivated() && !$licenceStore->isRevoked()
            ? app(\Flute\Core\ModulesManager\ModuleManager::class)->getWithheld()->map(static fn ($module): string => $module->title())->all()
            : [];
        $licence = app(\Flute\Core\ModulesManager\ModuleLicence::class);
        $licenceRuntime = $licence->runtimeCause(array_keys($licenceOff));
        $licenceDomain = $licenceOff === [] ? null : $licence->offDomain();
        $licenceCause = match (true) {
            $licenceRuntime !== null => $licenceRuntime,
            $licenceDomain === null => 'plan',
            $licenceDomain['moving'] => 'domain_moving',
            default => 'domain_mismatch',
        };
        $licenceLink = match ($licenceCause) {
            'plan' => $licenceOff === [] ? '' : $licence->renewUrl(),
            'ioncube' => \Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException::DOCS_URL,
            'php', 'damaged', 'domain_moving' => url('/admin/diagnostics/environment'),
            default => url('/admin/main-settings'),
        };
    } catch (\Throwable) {
        $licenceOff = [];
    }
@endphp
@if ($licenceOff !== [])
    @php
        $licenceKey = $licenceCause === 'plan' ? 'banner' : $licenceCause;
        $licenceText = $licenceCause === 'ioncube' && PHP_SAPI === 'frankenphp' ? 'ioncube_worker_text' : $licenceKey . '_text';
        $licenceLabel = match ($licenceCause) {
            'ioncube' => 'admin-marketplace.ioncube.install_guide',
            'php', 'damaged' => 'admin-modules.licence.domain_moving_action',
            default => 'admin-modules.licence.' . $licenceCause . '_action',
        };
        $licenceNames = count($licenceOff) > 6
            ? implode(', ', array_slice($licenceOff, 0, 5)) . ' ' . __('admin-modules.view.adds_more', ['count' => count($licenceOff) - 5])
            : implode(', ', $licenceOff);
        $licenceParams = ['modules' => $licenceNames, 'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION] + ($licenceDomain ?? []);
    @endphp
    <div class="flute-ui-page flute-licence-bar" data-module-licence-bar="{{ $licenceCause === 'plan' ? 'plan' : 'domain' }}">
        <div class="flute-alert flute-alert--warning" role="status">
            <span class="flute-alert__icon"><x-icon path="{{ $licenceCause === 'plan' ? 'sl.linear.danger-triangle' : 'sl.linear.global' }}" /></span>
            <div class="flute-alert__body">
                <p class="flute-alert__title">{{ __('admin-modules.licence.' . $licenceKey . '_title', $licenceParams) }}</p>
                <p class="flute-alert__text">{{ trans_choice('admin-modules.licence.' . $licenceText, count($licenceOff), $licenceParams) }}</p>
            </div>
            <div class="flute-alert__actions">
                @if ($licenceCause === 'plan')
                    <a class="flute-ui-button flute-ui-button--primary" href="{{ $licenceLink }}" target="_blank" rel="noopener" hx-boost="false">
                        <span class="flute-ui-button__label">{{ __('admin-modules.licence.renew') }}</span>
                        <x-icon path="sl.linear.arrow-right-up" />
                    </a>
                @else
                    <a class="flute-ui-button flute-ui-button--secondary" href="{{ $licenceLink }}" @if ($licenceCause === 'ioncube') target="_blank" rel="noopener" hx-boost="false" @endif>
                        <span class="flute-ui-button__label">{{ __($licenceLabel) }}</span>
                    </a>
                @endif
            </div>
        </div>
    </div>
@endif
