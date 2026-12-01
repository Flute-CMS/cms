<div data-wire-fragment="profile-socials" data-wire-surface="profile.edit" id="us-form-social">
    @include('flute::components.profile-tabs.edit.social', [
        'native' => true,
        'user' => $user,
        'socials' => $socials,
    ])
    @include('flute::components.profile-tabs.edit.telegram', ['user' => $user])
</div>
