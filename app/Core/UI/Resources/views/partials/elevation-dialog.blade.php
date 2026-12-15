{{-- The site's own dialog of the login confirmation. Kept apart from `elevation`: the admin shell includes that
     one too, and kit tags compiled there would bind to the admin's components for the site as well. --}}
<x-alert-dialog :id="$dialog" size="sm" :title="__('auth.reauth.title')" :keyboardDismiss="true" aria-describedby="{{ $dialog }}-message">
    <form id="{{ $dialog }}-form" method="dialog" novalidate>
        <p id="{{ $dialog }}-message" data-elevation-message></p>
        <x-textfield name="{{ $dialog }}-secret" type="password" :label="__('auth.reauth.password_label')" fullWidth required autofocus />
    </form>
    <x-slot:footer>
        <x-button type="outline-primary" htmlType="button" data-modal-close="{{ $dialog }}">{{ __('auth.reauth.cancel') }}</x-button>
        <x-button type="primary" htmlType="submit" form="{{ $dialog }}-form" data-elevation-submit>{{ __('auth.reauth.submit') }}</x-button>
        @if (!empty($social))
            <x-button type="primary" htmlType="button" data-elevation-social hidden>{{ __('auth.reauth.social_button', ['provider' => $social]) }}</x-button>
        @endif
    </x-slot:footer>
</x-alert-dialog>
