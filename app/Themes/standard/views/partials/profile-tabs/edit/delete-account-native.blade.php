@php
    /**
     * Identity always comes from the session, never the request body.
     */
    $daUser = $user ?? user()->getCurrentUser();
@endphp

@include('flute::components.profile-tabs.edit.delete-account', [
    'user' => $daUser,
])
