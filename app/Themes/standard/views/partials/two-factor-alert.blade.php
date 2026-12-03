@if (config('auth.two_factor.enabled') &&
        config('auth.two_factor.force') &&
        user()->isLoggedIn() &&
        !user()->getCurrentUser()->hasTwoFactorEnabled())
    <div id="two-factor-alert">
        <x-alert type="warning" icon="sl.linear.shield-warning" :withClose="false">
            <div class="two-factor-alert-content">
                <div class="two-factor-alert-text">
                    <strong>{{ __('auth.two_factor.alert_title') }}</strong>
                    <span>{{ __('auth.two_factor.alert_description') }}</span>
                </div>
                <div class="two-factor-alert-actions">
                    <x-button type="warning" size="tiny" href="{{ url('profile/settings#two-factor-settings') }}">
                        <x-icon path="sl.linear.shield-plus" />
                        {{ __('auth.two_factor.alert_enable') }}
                    </x-button>
                    <x-button type="outline-primary" size="tiny" data-two-factor-dismiss>
                        {{ __('auth.two_factor.alert_dismiss') }}
                    </x-button>
                </div>
            </div>
        </x-alert>
    </div>

    @push('footer')
        <script @nonce>
            window.__fluteTwoFactorAlert || document.addEventListener('click', function(event) {
                var alert = document.getElementById('two-factor-alert');
                if (alert && event.target instanceof Element && event.target.closest('[data-two-factor-dismiss]')) {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(function() { alert.remove(); }, 300);
                    sessionStorage.setItem('2fa_alert_dismissed', 'true');
                }
            });
            window.__fluteTwoFactorAlert = true;

            document.addEventListener('DOMContentLoaded', function() {
                if (sessionStorage.getItem('2fa_alert_dismissed') === 'true') {
                    var alert = document.getElementById('two-factor-alert');
                    if (alert) alert.remove();
                }
            });
        </script>
    @endpush
@endif
