<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.server" /></span>
    <p class="flute-empty-state__title">{{ __('admin-server.onboarding.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-server.onboarding.desc') }}</p>
    <div class="flute-empty-state__actions">
        <a class="flute-ui-button flute-ui-button--primary" href="{{ url('/admin/servers/add') }}">
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-server.buttons.add') }}</span>
        </a>
        <a
            class="flute-ui-button flute-ui-button--secondary flute-empty-state__brand"
            href="{{ url('/admin/servers/import?step=panel&panel=pterodactyl') }}"
        >
            <span class="flute-empty-state__brand-logo">@include('admin-server::logos.logo-pterodactyl')</span>
            <span>Pterodactyl</span>
        </a>
        <a
            class="flute-ui-button flute-ui-button--secondary flute-empty-state__brand"
            href="{{ url('/admin/servers/import?step=panel&panel=pelican') }}"
        >
            <span class="flute-empty-state__brand-logo">@include('admin-server::logos.logo-pelican')</span>
            <span>Pelican</span>
        </a>
        <a
            class="flute-ui-button flute-ui-button--secondary flute-empty-state__brand"
            href="{{ url('/admin/servers/import?step=panel&panel=myarena') }}"
        >
            <span class="flute-empty-state__brand-logo">@include('admin-server::logos.logo-myarena')</span>
            <span>MyArena</span>
        </a>
    </div>
</div>
