@php($surface = \Flute\Core\Modules\Auth\Wire\OwnerRecoverySurface::ID)
@php($proofFile = e(\Flute\Core\Modules\Auth\Services\OwnerRecovery::FILE))
{{-- The whole line is escaped first; only the file name gets a no-wrap span afterwards. --}}
@php($withFile = static fn(string $text): string => str_replace($proofFile, '<span class="owner-recovery__file">' . $proofFile . '</span>', e($text)))
<div class="owner-recovery" yoyo:ignore data-wire-fragment="{{ \Flute\Core\Modules\Auth\Wire\OwnerRecoverySurface::FRAGMENT }}" data-wire-surface="{{ $surface }}" data-step="{{ $step }}">
    @if (in_array($step, ['expired', 'choose', 'password', 'done'], true) && ($leftover ?? false))
        <x-alert type="warning" :withClose="false">
            {!! $withFile(__('owner-recovery.leftover', ['file' => \Flute\Core\Modules\Auth\Services\OwnerRecovery::FILE])) !!}
        </x-alert>
    @endif

    @switch($step)
        @case('code')
            @if (!empty($problem))
                <x-alert :type="$problem === 'throttled' ? 'warning' : 'danger'" :withClose="false">
                    {!! $withFile(__('owner-recovery.problems.' . $problem, ['file' => $file, 'minutes' => $minutes])) !!}
                </x-alert>
            @endif

            <ol class="owner-recovery__steps">
                <li>
                    <span>{{ __('owner-recovery.steps.create') }}</span>
                    <x-copy-value class="owner-recovery__value" :value="$file" />
                </li>
                <li>
                    <span>{{ __('owner-recovery.steps.paste') }}</span>
                    <x-copy-value class="owner-recovery__value owner-recovery__code" :value="$code" />
                </li>
                <li><span>{{ __('owner-recovery.steps.check') }}</span></li>
            </ol>

            <x-wire.form :surface="$surface" action="check" class="auth-form">
                <x-button type="accent" :submit="true" class="w-100" withLoading>
                    @t('owner-recovery.check')
                </x-button>
            </x-wire.form>

            <p class="owner-recovery__note">{{ __('owner-recovery.code_note', ['minutes' => $minutes]) }}</p>
        @break

        @case('expired')
            <x-alert type="warning" :withClose="false" :title="__('owner-recovery.expired_title')">
                {{ __('owner-recovery.expired_text') }}
            </x-alert>

            <x-wire.form :surface="$surface" action="renew" class="auth-form">
                <x-button type="accent" :submit="true" class="w-100" withLoading>
                    @t('owner-recovery.renew')
                </x-button>
            </x-wire.form>
        @break

        @case('choose')
            <x-alert type="success" :withClose="false">{{ __('owner-recovery.passed') }}</x-alert>

            <x-wire.form :surface="$surface" action="choose" class="auth-form">
                <x-radio-group name="user" :legend="__('owner-recovery.choose_legend')" required>
                    @foreach ($owners as $i => $owner)
                        <x-radio :value="$owner['id']" :label="$owner['label']" :checked="$i === 0" />
                    @endforeach
                </x-radio-group>

                <x-button type="accent" :submit="true" class="w-100" withLoading>
                    @t('owner-recovery.choose')
                </x-button>
            </x-wire.form>
        @break

        @case('password')
            <x-alert type="success" :withClose="false">
                {{ __('owner-recovery.password_for', ['account' => $account]) }}
            </x-alert>

            <x-wire.form :surface="$surface" action="reset" class="auth-form">
                <x-forms.field>
                    <x-forms.label for="password">@t('owner-recovery.password')</x-forms.label>
                    <x-fields.input type="password" name="password" id="password" data-field="password" toggle="true"
                        required autocomplete="new-password" autofocus placeholder="&nbsp;" />
                </x-forms.field>

                <x-forms.field>
                    <x-forms.label for="password_confirmation">@t('owner-recovery.password_confirmation')</x-forms.label>
                    <x-fields.input type="password" name="password_confirmation" id="password_confirmation"
                        data-field="password_confirmation" toggle="true" required autocomplete="new-password"
                        placeholder="&nbsp;" />
                </x-forms.field>

                @if ($twoFactor)
                    <x-fields.checkbox name="no_2fa" id="no_2fa" :label="__('owner-recovery.no_2fa')"
                        :description="__('owner-recovery.no_2fa_hint')" />
                @endif

                <x-button type="accent" :submit="true" class="w-100" withLoading>
                    @t('owner-recovery.save')
                </x-button>
            </x-wire.form>

            <p class="owner-recovery__note">@t('owner-recovery.signout_note')</p>
        @break

        @case('none')
            <x-alert type="danger" :withClose="false" :title="__('owner-recovery.none_title')">
                {{ __('owner-recovery.none_text') }}
            </x-alert>
        @break

        @case('done')
            <x-alert type="success" :withClose="false" :title="__('owner-recovery.done_title')">
                {{ __('owner-recovery.done_text', ['account' => $account]) }}
            </x-alert>

            <x-account-button to="login" type="accent" class="w-100">@t('owner-recovery.login')</x-account-button>
        @break
    @endswitch
</div>
