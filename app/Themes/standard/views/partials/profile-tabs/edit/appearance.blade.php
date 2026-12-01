@if (config('app.change_theme'))
    @php($paUser = $user ?? user()->getCurrentUser())
    @php($currentTheme = cookie()->has('theme') ? cookie()->get('theme') : 'system')
    <div class="us-form" id="us-form-appearance" yoyo:ignore>
        <section class="us-group" id="theme-settings">
            <header class="us-group__head">
                <h3 class="us-group__title">
                    {{ __('profile.edit.main.profile_theme.title') }}
                    @include('flute::partials.profile-tabs.edit.saved')
                </h3>
                <p class="us-group__desc">{{ __('profile.edit.shell.autosave_hint') }}</p>
            </header>

            <div class="us-group__body us-group__body--plain">
                {{-- Native radios: one tab stop, arrow keys move the choice. Previews use [data-theme-preview]. --}}
                <div class="theme-picker" role="radiogroup" aria-label="{{ __('profile.edit.main.profile_theme.title') }}">
                    @foreach (['light', 'dark', 'system'] as $theme)
                        <label class="theme-picker__card">
                            <input type="radio" name="theme" value="{{ $theme }}" @checked($currentTheme === $theme)
                                class="theme-picker__input" data-save-theme>
                            <span class="theme-picker__preview" aria-hidden="true">
                                @foreach ($theme === 'system' ? ['light', 'dark'] : [$theme] as $palette)
                                    <span class="theme-picker__mockup" data-theme-preview="{{ $palette }}">
                                        <span class="theme-picker__side">
                                            <span class="theme-picker__dot"></span>
                                            <span class="theme-picker__line"></span>
                                            <span class="theme-picker__line"></span>
                                            <span class="theme-picker__line theme-picker__line--short"></span>
                                        </span>
                                        <span class="theme-picker__body">
                                            <span class="theme-picker__block theme-picker__block--wide"></span>
                                            <span class="theme-picker__block"></span>
                                            <span class="theme-picker__block"></span>
                                        </span>
                                    </span>
                                @endforeach
                            </span>
                            <span class="theme-picker__label">{{ __("profile.edit.main.profile_theme.fields.{$theme}.label") }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        </section>
    </div>
@endif
