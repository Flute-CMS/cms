@php($pmUser = $user ?? user()->getCurrentUser())
{{-- Appearance and identity live in one place, the profile editor; this tab keeps privacy. --}}
<div class="us-form" id="us-form-main" yoyo:ignore>
    <section class="us-group" id="profile-appearance">
        <div class="us-row">
            <div class="pe-launch">
                <span class="pe-launch__art" aria-hidden="true">{!! $pmUser->getAvatar(true, ['size' => 44]) !!}</span>
                <span class="us-row__label">
                    <span class="us-row__name">{{ __('profile.edit.shell.appearance_row') }}</span>
                    <span class="us-row__hint">{{ __('profile.edit.shell.appearance_row_hint') }}</span>
                </span>
            </div>
            <x-button type="tertiary" size="small" class="w-auto" data-modal-open="profile-editor-modal">
                <x-icon path="sl.linear.pen" />
                {{ __('profile.edit.shell.open_editor') }}
            </x-button>
        </div>
    </section>

    <x-wire.form surface="profile.edit" action="savePrivacy" data-us-dirty>
        <section class="us-group" id="privacy-settings">
            <header class="us-group__head">
                <h3 class="us-group__title">{{ __('profile.edit.main.profile_privacy.title') }}</h3>
                <p class="us-group__desc">{{ __('profile.edit.main.profile_privacy.description') }}</p>
            </header>

            <div class="us-group__body us-choices">
                @foreach (['visible' => 'sl.linear.earth', 'hidden' => 'sl.linear.lock-keyhole'] as $pmPrivacy => $pmIcon)
                    @php($pmChecked = ($pmPrivacy === 'hidden') === (bool) $pmUser->hidden)
                    <label class="us-choice">
                        <span class="us-choice__icon"><x-icon path="{{ $pmIcon }}" /></span>
                        <span class="us-row__label">
                            <span class="us-row__name">{{ __("profile.edit.main.profile_privacy.fields.{$pmPrivacy}.label") }}</span>
                            <span class="us-row__hint">{{ __("profile.edit.main.profile_privacy.fields.{$pmPrivacy}.info") }}</span>
                        </span>
                        <input type="radio" class="us-choice__radio" name="privacy" value="{{ $pmPrivacy }}" @checked($pmChecked)>
                    </label>
                @endforeach
            </div>
        </section>

        @include('flute::partials.profile-tabs.edit.savebar')
    </x-wire.form>
</div>
