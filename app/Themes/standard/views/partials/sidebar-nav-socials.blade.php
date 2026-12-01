@php($socials = footer()->socials()->all())
@if (!empty($socials))
    <div class="sidebar-nav__socials">
        @foreach ($socials as $social)
            <a class="sidebar-nav__icon-btn" href="{{ \Flute\Core\Support\UrlSupport::external((string) $social->url) ?? url((string) $social->url) }}" target="_blank"
                rel="noopener noreferrer" aria-label="{{ transValue($social->name) }}"
                data-tooltip="{{ transValue($social->name) }}" data-tooltip-placement="top">
                <x-icon path="{{ $social->icon }}" />
            </a>
        @endforeach
    </div>
@endif
