@if (sizeof($socials) > 0)
    <section class="us-group us-connections">
        <header class="us-group__head">
            <h3 class="us-group__title">{{ __('profile.edit.social.login_title') }}</h3>
            <p class="us-group__desc">{{ __('profile.edit.social.login_description') }}</p>
        </header>

        <ul class="us-conn-list" role="list">
            @foreach ($socials as $network)
                @php
                    $userNetwork = $user->hasSocialNetwork($network->key) ? $user->getSocialNetwork($network->key) : null;
                    $socialUrl = \Flute\Core\Support\UrlSupport::isHref((string) $userNetwork?->url) ? $userNetwork->url : null;
                    if ($userNetwork && $network->key === 'Discord' && !empty($userNetwork->value)) {
                        $socialUrl = 'https://discord.com/users/' . $userNetwork->value;
                    }
                    $photoUrl = $userNetwork?->getAdditional()['photoUrl'] ?? null;
                    $networkName = __($network->key);
                @endphp

                <li class="us-conn {{ $userNetwork ? 'is-linked' : '' }}">
                    <span class="us-conn__mark" aria-hidden="true"><x-icon path="{{ $network->icon }}" /></span>

                    <div class="us-conn__body">
                        <span class="us-conn__name">{{ $networkName }}</span>
                        @if ($userNetwork)
                            <div class="us-conn__meta">
                                <span class="us-conn__who">
                                    @if ($photoUrl)
                                        <img src="{{ $photoUrl }}" alt="" loading="lazy" data-img-error="remove">
                                    @endif
                                    {{ __('profile.edit.social.linked_as') }}
                                    @if ($socialUrl)
                                        <a href="{{ $socialUrl }}" target="_blank" rel="noopener noreferrer"
                                            aria-label="{{ __('profile.visit_social', ['network' => $networkName]) }}">{{ $userNetwork->name ?: $networkName }}</a>
                                    @else
                                        <b>{{ $userNetwork->name ?: $networkName }}</b>
                                    @endif
                                </span>
                                <x-wire.form surface="profile.edit" action="changeVisibility" class="us-conn__visibility">
                                    <input type="hidden" name="socialKey" value="{{ $network->key }}">
                                    <span>{{ __($userNetwork->hidden ? 'profile.edit.social.hidden' : 'profile.edit.social.visible') }}</span>
                                    <span aria-hidden="true">·</span>
                                    <button type="submit" class="us-conn__textbtn">
                                        {{ __($userNetwork->hidden ? 'profile.edit.social.show' : 'profile.edit.social.hide') }}
                                    </button>
                                </x-wire.form>
                            </div>
                        @else
                            <span class="us-conn__meta">{{ __('profile.edit.social.not_linked') }}</span>
                        @endif
                    </div>

                    <div class="us-conn__action">
                        @if ($userNetwork)
                            <x-wire.form surface="profile.edit" action="removeSocial"
                                confirm="{{ __('profile.edit.social.unlink_confirm', ['network' => $networkName]) }}">
                                <input type="hidden" name="socialKey" value="{{ $network->key }}">
                                <x-button type="ghost" size="small" class="w-auto us-conn__unlink" submit>
                                    {{ __('profile.edit.social.unlink') }}
                                </x-button>
                            </x-wire.form>
                        @else
                            <x-button type="tertiary" size="small" class="w-auto"
                                data-connect="{{ url('profile/social/bind/' . $network->key) }}?popup=1">
                                {{ __('profile.edit.social.connect') }}
                            </x-button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
