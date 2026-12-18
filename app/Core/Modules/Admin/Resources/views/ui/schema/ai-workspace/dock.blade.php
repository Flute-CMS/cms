        <div class="flute-aip__dock">
            <button type="button" class="flute-shell__ai-jump flute-aip__jump" data-ai-jump hidden aria-label="{{ __('admin.shell.ai.jump_down') }}">
                <x-icon path="sl.linear.arrow-down" />
            </button>
            <div class="flute-shell__ai-offline flute-aip__offline">
                <x-icon path="sl.linear.wi-fi-router-minimalistic" />
                <span>{{ __('admin.shell.ai.offline') }}</span>
            </div>
            <div class="flute-shell__ai-limitbar" data-ai-limitbar hidden>
                <x-icon path="sl.linear.spedometer-middle" />
                <span data-ai-limitbar-text>{{ __('admin.shell.ai.limit_over') }}</span>
                <a data-ai-limit-topup href="#" target="_blank" rel="noopener" hidden>{{ __('admin.shell.ai.plan_topup') }}</a>
                <a data-ai-subscribe data-ai-limit-change href="{{ ai()->offerUrl() }}" target="_blank" rel="noopener">{{ __('admin.shell.ai.plan_upgrade') }}</a>
            </div>
            @php
                // A panel that works keeps the notice hidden for a plan that lapses while it is open.
                $aiOffer = ai()->offer() ?? \Flute\Core\Ai\AiOffer::Subscribe;
                $aiOfferUrl = ai()->offerUrl();
            @endphp
            <div class="flute-aip__notice" data-ai-paywall @if ($aiEnabled) hidden @endif>
                <span class="flute-aip__notice-text">
                    <b>{{ __('admin.shell.ai.paywall_title') }}</b>
                    <small data-ai-paywall-lead>{{ $aiOffer->text() }}</small>
                </span>
                @if ($aiOfferUrl !== '' && $aiOffer === \Flute\Core\Ai\AiOffer::Key)
                    <button type="button" class="flute-shell__ai-plan-cta"
                        data-flute-surface-open="{{ \Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface::ID }}" data-surface-params='{"type":"modal"}'>{{ $aiOffer->action() }}</button>
                @elseif ($aiOfferUrl !== '')
                    <a class="flute-shell__ai-plan-cta" @if ($aiOffer->external()) data-ai-subscribe target="_blank" rel="noopener" @endif href="{{ $aiOfferUrl }}">{{ $aiOffer->action() }}</a>
                @endif
                @if ($aiOffer !== \Flute\Core\Ai\AiOffer::Settings && app()->has(\Flute\Core\Ai\AiGateway::class))
                    <a class="flute-shell__ai-plan-cta is-ghost" href="{{ \Flute\Admin\Packages\MainSettings\Support\SettingsPlacement::urlOf('ai') }}">{{ __('admin.shell.ai.plan_settings') }}</a>
                @endif
            </div>
            <div class="flute-shell__ai-queue" data-ai-queue hidden></div>

            <div class="flute-aip__live" data-ai-live hidden></div>

            <div class="flute-shell__ai-box flute-aip__box fx-beam" data-ai-behavior-wrap>
                <div class="flute-shell__ai-menu" data-ai-menu hidden></div>

                <div class="flute-aip__files" data-ai-files hidden></div>

                <div class="flute-aichips" data-ai-chips hidden></div>

                <div class="flute-aip__popwrap flute-aip__lead">
                    <button type="button" class="flute-aip__round" data-ai-pop-toggle="ai-plus" aria-haspopup="true" aria-expanded="false"
                        aria-label="{{ __('admin.shell.ai.composer.plus') }}" data-tooltip="{{ __('admin.shell.ai.composer.plus') }}">
                        <x-icon path="lu.plus" />
                    </button>
                    <div class="flute-shell__pop flute-aip__pop flute-aimenu" data-ai-pop="ai-plus" role="menu" hidden>
                        <button type="button" class="flute-aimenu__row" role="menuitem" data-ai-attach>
                            <x-icon path="lu.paperclip" class="flute-aimenu__icon" />
                            <span class="flute-aimenu__text"><b>{{ __('admin.shell.ai.composer.upload') }}</b></span>
                        </button>
                        <button type="button" class="flute-aimenu__row" role="menuitem" data-ai-attach-library>
                            <x-icon path="lu.image" class="flute-aimenu__icon" />
                            <span class="flute-aimenu__text"><b>{{ __('admin.shell.ai.composer.library') }}</b></span>
                        </button>
                        <button type="button" class="flute-aimenu__row" role="menuitemcheckbox" aria-checked="true" data-ai-page-toggle>
                            <x-icon path="lu.app-window" class="flute-aimenu__icon" />
                            <span class="flute-aimenu__text"><b>{{ __('admin.shell.ai.composer.page') }}</b></span>
                            <span class="flute-aimenu__switch" aria-hidden="true"></span>
                        </button>
                        <div class="flute-aimenu__label">{{ __('admin.shell.ai.composer.recent') }}</div>
                        <div class="flute-aimenu__recent" data-ai-recent data-empty="{{ __('admin.shell.ai.composer.recent_empty') }}"></div>
                    </div>
                    <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple hidden data-ai-file>
                </div>

                <textarea
                    class="flute-shell__ai-input flute-aip__input"
                    rows="1"
                    placeholder="{{ __($aiEnabled ? 'admin.shell.ai.placeholder' : 'admin.shell.ai.placeholder_locked') }}"
                    data-placeholder-open="{{ __('admin.shell.ai.placeholder') }}"
                    data-placeholder-locked="{{ __('admin.shell.ai.placeholder_locked') }}"
                    aria-label="{{ __('admin.shell.ai.placeholder') }}"
                    autocomplete="off"
                    data-ai-input
                ></textarea>

                <div class="flute-aip__next" data-ai-next hidden>
                    <span class="flute-aip__next-text" data-ai-next-text aria-hidden="true"></span>
                    <button type="button" class="flute-aip__next-key" data-ai-next-accept tabindex="-1"
                        aria-label="{{ __('admin.shell.ai.composer.next_accept') }}" data-tooltip="{{ __('admin.shell.ai.composer.next_accept') }}">
                        <x-icon path="tb.outline.arrow-bar-to-right" />
                        <span>Tab</span>
                    </button>
                </div>

                <div class="flute-aip__tools">
                    <div class="flute-aip__popwrap" data-ai-plan-wrap hidden>
                        <button type="button" class="flute-aip__round flute-aip__ring" data-ai-pop-toggle="ai-plan" data-ai-ring aria-haspopup="true" aria-expanded="false"
                            aria-label="{{ __('admin.shell.ai.plan_sub_title') }}" data-tooltip="{{ __('admin.shell.ai.plan_sub_title') }}">
                            <i aria-hidden="true"></i>
                        </button>
                        <div class="flute-shell__pop flute-aip__pop flute-aip__pop--right" data-ai-pop="ai-plan" hidden>
                            <div class="flute-shell__ai-usage-head">
                                <span class="flute-shell__pop-title">{{ __('admin.shell.ai.plan_sub_title') }}</span>
                                <span class="flute-shell__ai-plan-badge" data-ai-top-badge>{{ __('admin.shell.ai.plan_none') }}</span>
                            </div>
                            <div data-ai-top-usage hidden>
                                <div class="flute-shell__ai-usage-row">
                                    <span>{{ __('admin.shell.ai.plan_usage') }}</span>
                                    <small data-ai-top-used></small>
                                </div>
                                <div class="flute-shell__ai-usage-bar"><i data-ai-top-bar></i></div>
                            </div>
                            <div data-ai-top-fast hidden>
                                <div class="flute-shell__ai-usage-row">
                                    <span>{{ __('admin.shell.ai.speed_fast_used') }}</span>
                                    <small data-ai-top-fast-used data-bought="{{ __('admin.shell.ai.speed_fast_bought') }}"></small>
                                </div>
                                <div class="flute-shell__ai-usage-bar" data-ai-top-fast-meter><i data-ai-top-fast-bar></i></div>
                            </div>
                            <small class="flute-shell__ai-plan-detail" data-ai-top-date hidden></small>
                            <p class="flute-shell__ai-top-note" data-ai-top-note hidden></p>
                            <div class="flute-shell__ai-plan-links">
                                <a class="flute-shell__ai-plan-cta" data-ai-top-topup href="#" target="_blank" rel="noopener" hidden>{{ __('admin.shell.ai.plan_topup') }}</a>
                                <a class="flute-shell__ai-plan-cta" data-ai-top-manage href="{{ ai()->offerUrl() }}" target="_blank" rel="noopener">{{ __('admin.shell.ai.plan_manage') }}</a>
                                <a class="flute-shell__ai-plan-cta is-ghost" href="{{ \Flute\Admin\Packages\MainSettings\Support\SettingsPlacement::urlOf('ai') }}">{{ __('admin.shell.ai.plan_settings') }}</a>
                            </div>
                        </div>
                    </div>
                    <div class="flute-aip__popwrap">
                        <button type="button" class="flute-aip__auto" data-ai-pop-toggle="ai-settings" aria-haspopup="true" aria-expanded="false"
                            aria-label="{{ __('admin.shell.ai.composer.settings') }}" data-tooltip="{{ __('admin.shell.ai.composer.access') }}">
                            <x-icon path="sl.linear.shield-check" class="flute-aip__auto-icon" />
                            <x-icon path="sl.linear.bolt" class="flute-aip__auto-fast" data-ai-speed-mark hidden />
                            <span data-ai-access-label data-approve="{{ __('admin.shell.ai.composer.access_approve') }}"
                                data-full="{{ __('admin.shell.ai.composer.access_full') }}">{{ __('admin.shell.ai.composer.access_approve') }}</span>
                            <i class="flute-aip__auto-dot" aria-hidden="true"></i>
                            <x-icon path="lu.chevron-down" class="flute-aip__auto-caret" />
                        </button>
                        <div class="flute-shell__pop flute-aip__pop flute-aip__pop--right flute-aimenu" data-ai-pop="ai-settings" role="menu" hidden>
                            <div class="flute-aimenu__label">{{ __('admin.shell.ai.composer.access') }}</div>
                            @foreach (['approve', 'full'] as $behaviorKey)
                                <button type="button" class="flute-aimenu__row" role="menuitemradio" aria-checked="false" data-ai-behavior="{{ $behaviorKey }}">
                                    <span class="flute-aimenu__text">
                                        <b>{{ __('admin.shell.ai.behavior_' . $behaviorKey) }}</b>
                                        <small>{{ __('admin.shell.ai.behavior_' . $behaviorKey . '_hint') }}</small>
                                    </span>
                                    <x-icon path="lu.check" class="flute-aimenu__check" />
                                </button>
                            @endforeach
                            {{-- Shown by the plan answer only while the site has fast answers to offer. --}}
                            <div data-ai-speed hidden>
                                <div class="flute-aimenu__label">{{ __('admin.shell.ai.speed') }}</div>
                                <button type="button" class="flute-aimenu__row" role="menuitemradio" aria-checked="true" data-ai-speed-pick="fast">
                                    <span class="flute-aimenu__text">
                                        <b>{{ __('admin.shell.ai.speed_fast') }}</b>
                                        <small data-ai-speed-left data-template="{{ __('admin.shell.ai.speed_fast_left', ['pct' => '{pct}']) }}"
                                            data-bought="{{ __('admin.shell.ai.speed_fast_bought') }}"></small>
                                    </span>
                                    <x-icon path="lu.check" class="flute-aimenu__check" />
                                </button>
                                <button type="button" class="flute-aimenu__row" role="menuitemradio" aria-checked="false" data-ai-speed-pick="normal">
                                    <span class="flute-aimenu__text">
                                        <b>{{ __('admin.shell.ai.speed_normal') }}</b>
                                        <small>{{ __('admin.shell.ai.speed_normal_hint') }}</small>
                                    </span>
                                    <x-icon path="lu.check" class="flute-aimenu__check" />
                                </button>
                            </div>
                            @if (user()->can('admin.boss'))
                                <button type="button" class="flute-aimenu__row" role="menuitemcheckbox" aria-pressed="false" data-ai-unlimited>
                                    <span class="flute-aimenu__text">
                                        <b>{{ __('admin.shell.ai.unlimited.toggle') }}</b>
                                        <small>{{ __('admin.shell.ai.unlimited.hint') }}</small>
                                    </span>
                                    <span class="flute-aimenu__switch" aria-hidden="true"></span>
                                </button>
                            @endif
                        </div>
                    </div>

                    <select data-ai-behavior-select hidden aria-hidden="true" tabindex="-1">
                        @foreach (['ask', 'look', 'approve', 'full'] as $behaviorKey)
                            <option value="{{ $behaviorKey }}">{{ $behaviorKey }}</option>
                        @endforeach
                    </select>

                    <button type="button" class="flute-shell__ai-mic" data-ai-mic aria-pressed="false"
                        aria-label="{{ __('admin.shell.ai.voice') }}" data-tooltip="{{ __('admin.shell.ai.voice') }}">
                        <x-icon path="lu.mic" />
                    </button>

                    <button type="button" class="flute-shell__ai-send fx-metal" data-ai-send data-tooltip="{{ __('admin.shell.ai.send') }}" aria-label="{{ __('admin.shell.ai.send') }}">
                        <x-icon path="lu.arrow-up" class="flute-shell__ai-send-go" />
                        <x-icon path="lu.square" class="flute-shell__ai-send-stop" />
                    </button>
                </div>
            </div>

            <p class="flute-aip__ctxline" data-ai-ctxline hidden>
                <span data-ai-ctxline-text data-template="{{ __('admin.shell.ai.composer.sees') }}"></span>
                <span aria-hidden="true">·</span>
                <button type="button" data-ai-ctxline-off>{{ __('admin.shell.ai.composer.unsee') }}</button>
            </p>

            <div class="flute-aip__ideas" data-ai-ideas></div>

            <template data-ai-ideas-bank>
                @foreach ($aiIdeas as $idea)
                    <button type="button" class="flute-aip__idea" data-group="{{ $idea['group'] ?? 'ask' }}" data-ai-suggest="{{ $idea['text'] }}">
                        <x-icon :path="$idea['icon']" />
                        <span>{{ $idea['text'] }}</span>
                    </button>
                @endforeach
            </template>

            <p class="flute-aip__fineprint">{{ __('admin.shell.ai.disclaimer') }}</p>

            @foreach (['full' => ['risk', ['auto', 'asks', 'undo', 'scope']], 'unlimited' => ['unlimited', ['limit', 'cost', 'stop', 'scope']]] as $aiModal => [$aiModalKey, $aiFacts])
                <template data-ai-modal="{{ $aiModal }}">
                    <div class="flute-confirm flute-airisk">
                        <div class="flute-confirm__backdrop" data-ai-modal-cancel></div>
                        <div class="flute-confirm__panel" role="alertdialog" aria-modal="true" aria-labelledby="flute-airisk-{{ $aiModal }}" aria-describedby="flute-airisk-{{ $aiModal }}-lead">
                            <h3 class="flute-confirm__title" id="flute-airisk-{{ $aiModal }}">{{ __("admin.shell.ai.{$aiModalKey}.title") }}</h3>
                            <p class="flute-confirm__message" id="flute-airisk-{{ $aiModal }}-lead">{{ __("admin.shell.ai.{$aiModalKey}.lead") }}</p>
                            <dl class="flute-airisk__facts">
                                @foreach ($aiFacts as $aiFact)
                                    <div class="flute-airisk__fact">
                                        <dt>{{ __("admin.shell.ai.{$aiModalKey}.facts.{$aiFact}.k") }}</dt>
                                        <dd>{{ __("admin.shell.ai.{$aiModalKey}.facts.{$aiFact}.v", ['turns' => (int) config('ai.unlimited.max_turns', 300), 'min' => (int) config('ai.unlimited.max_minutes', 60)]) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            <div class="flute-airisk__foot">
                                @if ($aiModal === 'full')
                                    <label class="flute-airisk__remember">
                                        <input type="checkbox" data-ai-modal-remember>
                                        <span>{{ __('admin.shell.ai.risk.remember') }}</span>
                                    </label>
                                @endif
                                <button type="button" class="flute-airisk__btn" data-ai-modal-cancel>{{ __('def.cancel') }}</button>
                                <button type="button" class="flute-airisk__btn is-primary" data-ai-modal-ok>{{ __("admin.shell.ai.{$aiModalKey}.confirm") }}</button>
                            </div>
                        </div>
                    </div>
                </template>
            @endforeach
        </div>
