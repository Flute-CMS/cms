@include('flute::components.auth.register-native', [
    'native' => true,
    'formEvent' => $formEvent ?? null,
    'name' => $name ?? '',
    'login' => $login ?? '',
    'email' => $email ?? '',
    'password' => $password ?? '',
    'password_confirmation' => $password_confirmation ?? '',
    'token' => $token ?? null,
])
