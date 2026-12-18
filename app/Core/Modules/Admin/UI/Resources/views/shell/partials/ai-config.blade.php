        {{-- `enabled` mirrors AiController::stream(): byok key OR an activated
             platform installation. `app.flute_key` alone is not enough — the key
             may be set but never activated, and the chip/panel must agree. --}}
        @php
            $aiOffer = ai()->offer();
        @endphp
        window.FluteAIBackend = {
            enabled: {!! json_encode(ai()->available()) !!},
            {{-- The entry points are shown to admin.ai holders either way; disabled ones open the offer. --}}
            entry: {!! json_encode(ai()->assistant()) !!},
            offer: {!! json_encode(ai()->offerUrl()) !!},
            offerText: {!! json_encode($aiOffer?->text()) !!},
            offerAction: {!! json_encode($aiOffer?->action()) !!},
            offerTab: {!! json_encode($aiOffer?->external() ?? true) !!},
            voiceMax: {!! json_encode((int) config('ai.voice_max_seconds', 120)) !!},
            nextPrompt: {!! json_encode((bool) config('ai.next_prompt', true)) !!},
            base: {!! json_encode((string) url('/admin/ai')) !!},
            settings: {!! json_encode(\Flute\Admin\Packages\MainSettings\Support\SettingsPlacement::urlOf('ai')) !!},
            {{-- "While you wait" of long runs: a local clip (config ai.wait_video = path without
                 extension under public/, null = none) — absent files mean the snake only. --}}
            waitVideo: {!! json_encode((static function (): ?array {
                $base = config('ai.wait_video');
                if (!is_string($base) || $base === '' || str_contains($base, '..') || !is_file(path('public/' . ltrim($base, '/') . '.mp4'))) {
                    return null;
                }
                $webm = is_file(path('public/' . ltrim($base, '/') . '.webm'));

                return ['mp4' => asset(ltrim($base, '/') . '.mp4'), 'webm' => $webm ? asset(ltrim($base, '/') . '.webm') : null];
            })(), JSON_UNESCAPED_SLASHES) !!},
            hljs: {!! json_encode((string) app(\Flute\Core\Template\TemplateAssets::class)->assetFunction('Core/Modules/Admin/UI/Resources/assets/third-party/highlight.min.js', true)) !!}
        };
        window.FluteAIL10n = {
            stop: {!! json_encode(__('admin.shell.ai.stop')) !!},
            voice: {
                subscription: {!! json_encode(__('admin.shell.ai.dictation.subscription')) !!},
                subscribe: {!! json_encode(__('admin.shell.ai.dictation.subscribe')) !!},
                quota: {!! json_encode(__('admin.shell.ai.dictation.quota')) !!},
                too_large: {!! json_encode(__('admin.shell.ai.dictation.too_large')) !!},
                unsupported: {!! json_encode(__('admin.shell.ai.dictation.unsupported')) !!},
                consent: {!! json_encode(__('admin.shell.ai.dictation.consent')) !!},
                failed: {!! json_encode(__('admin.shell.ai.dictation.failed')) !!},
                fallback: {!! json_encode(__('admin.shell.ai.dictation.fallback')) !!},
                denied: {!! json_encode(__('admin.shell.ai.dictation.denied')) !!},
            },
            send: {!! json_encode(__('admin.shell.ai.send')) !!},
            copy: {!! json_encode(__('admin.shell.ai.copy')) !!},
            copied: {!! json_encode(__('admin.shell.ai.copied')) !!},
            thinking: {!! json_encode(__('admin.shell.ai.thinking')) !!},
            retry: {!! json_encode(__('admin.shell.ai.retry')) !!},
            good: {!! json_encode(__('admin.shell.ai.good')) !!},
            bad: {!! json_encode(__('admin.shell.ai.bad')) !!},
            you: {!! json_encode(__('admin.shell.ai.you')) !!},
            exportLabel: {!! json_encode(__('admin.shell.ai.export')) !!},
            dock: {!! json_encode((static function (): array {
                $keys = ['tip', 'tip_off', 'close', 'expand', 'new', 'history', 'resize', 'page', 'remove', 'sent_with', 'selection', 'palette_ask', 'palette_hint',
                    'q_error', 'q_log', 'q_logfile', 'q_record', 'kind_error', 'kind_log', 'kind_logfile', 'kind_player', 'kind_server', 'kind_invoice', 'kind_action',
                    'st_working', 'st_steps', 'st_waiting', 'st_done', 'st_error'];
                $out = ['ask' => __('admin.shell.ai.ask_about'), 'ideas' => [], 'starters' => []];
                foreach (['page', 'ask', 'check', 'do', 'hint'] as $key) {
                    $out['starters'][$key] = __('admin.shell.ai.dock.starters.' . $key);
                }
                foreach ($keys as $key) {
                    $out[$key] = __('admin.shell.ai.dock.' . $key);
                }
                foreach (['errors', 'logs', 'players', 'servers', 'payment', 'roles', 'main-settings'] as $section) {
                    $out['ideas'][$section] = array_map(static fn (int $i): string => __("admin.shell.ai.dock.ideas.{$section}.{$i}"), [0, 1, 2]);
                }

                return $out;
            })(), JSON_UNESCAPED_UNICODE) !!},
            thinkLabel: {!! json_encode(__('admin.shell.ai.think_label')) !!},
            thinkDone: {!! json_encode(__('admin.shell.ai.think_done')) !!},
            refs: {!! json_encode([
                'site' => __('admin.shell.ai.refs.site'),
                'sources' => __('admin.shell.ai.refs.sources'),
                'open' => __('admin.shell.ai.refs.open'),
                'table' => __('admin.shell.ai.refs.table'),
                'kind' => array_combine(\Flute\Admin\UI\Shell\AiKitConfig::SOURCE_KINDS, array_map(static fn (string $k): string => __('admin.shell.ai.refs.kind.' . $k), \Flute\Admin\UI\Shell\AiKitConfig::SOURCE_KINDS)),
            ], JSON_UNESCAPED_UNICODE) !!},
            changes: {
                applied: {!! json_encode(__('admin.shell.ai.changes_applied')) !!},
                undo: {!! json_encode(__('admin.shell.ai.changes_undo')) !!},
                undone: {!! json_encode(__('admin.shell.ai.changes_undone')) !!},
                failed: {!! json_encode(__('admin.shell.ai.changes_failed')) !!}
            },
            toolDemo: {!! json_encode(__('admin.shell.ai.tool_demo')) !!},
            toolLogs: {!! json_encode(__('admin.shell.ai.tool_logs')) !!},
            toolPerf: {!! json_encode(__('admin.shell.ai.tool_perf')) !!},
            toolDb: {!! json_encode(__('admin.shell.ai.tool_db')) !!},
            toolModule: {!! json_encode(__('admin.shell.ai.tool_module')) !!},
            allow: {!! json_encode(__('admin.shell.ai.allow')) !!},
            deny: {!! json_encode(__('admin.shell.ai.deny')) !!},
            allowRest: {!! json_encode(__('admin.shell.ai.allow_rest')) !!},
            denyNote: {!! json_encode(__('admin.shell.ai.deny_note')) !!},
            rewriteAsk: {!! json_encode(__('admin.shell.ai.rewrite_ask')) !!},
            rewriteUndo: {!! json_encode(__('admin.shell.ai.rewrite_undo')) !!},
            rewriteKeep: {!! json_encode(__('admin.shell.ai.rewrite_keep')) !!},
            denied: {!! json_encode(__('admin.shell.ai.denied')) !!},
            needApproval: {!! json_encode(__('admin.shell.ai.need_approval')) !!},
            revert: {!! json_encode(__('admin.shell.ai.revert')) !!},
            fork: {!! json_encode(__('admin.shell.ai.fork')) !!},
            newDialog: {!! json_encode(__('admin.shell.ai.new_dialog')) !!},
            deleteLabel: {!! json_encode(__('admin.shell.ai.delete')) !!},
            closeTab: {!! json_encode(__('admin.shell.ai.close_tab')) !!},
            sec: {!! json_encode(__('admin.shell.ai.sec')) !!},
            behaviors: {
                ask: {!! json_encode(__('admin.shell.ai.behavior_ask')) !!},
                look: {!! json_encode(__('admin.shell.ai.behavior_look')) !!},
                approve: {!! json_encode(__('admin.shell.ai.behavior_approve')) !!},
                full: {!! json_encode(__('admin.shell.ai.behavior_full')) !!}
            },
            {{-- The composer chip needs a label that fits next to the field;
                 the menu and the tooltip keep the full sentence. --}}
            behaviorsShort: {
                ask: {!! json_encode(__('admin.shell.ai.behavior_short_ask')) !!},
                look: {!! json_encode(__('admin.shell.ai.behavior_short_look')) !!},
                approve: {!! json_encode(__('admin.shell.ai.behavior_short_approve')) !!},
                full: {!! json_encode(__('admin.shell.ai.behavior_short_full')) !!}
            },
            deniedReadonly: {!! json_encode(__('admin.shell.ai.denied_readonly')) !!},
            planTitle: {!! json_encode(__('admin.shell.ai.plan_title')) !!},
            planRun: {!! json_encode(__('admin.shell.ai.plan_run')) !!},
            planReject: {!! json_encode(__('admin.shell.ai.plan_reject')) !!},
            planDenied: {!! json_encode(__('admin.shell.ai.plan_denied')) !!},
            planDone: {!! json_encode(__('admin.shell.ai.plan_done')) !!},
            planThink: {!! json_encode(__('admin.shell.ai.plan_think')) !!},
            planSteps: {!! json_encode(__('admin.shell.ai.plan_steps')) !!},
            planCount: {!! json_encode(__('admin.shell.ai.plan_count')) !!},
            toolSql: {!! json_encode(__('admin.shell.ai.tool_sql')) !!},
            toolWrite: {!! json_encode(__('admin.shell.ai.tool_write')) !!},
            menuCommands: {!! json_encode(__('admin.shell.ai.menu_commands')) !!},
            menuContext: {!! json_encode(__('admin.shell.ai.menu_context')) !!},
            mentionPage: {!! json_encode(__('admin.shell.ai.mention_page')) !!},
            mentionSection: {!! json_encode(__('admin.shell.ai.mention_section')) !!},
            mentionTable: {!! json_encode(__('admin.shell.ai.mention_table')) !!},
            cmds: {
                plan: { t: {!! json_encode(__('admin.shell.ai.cmd_plan')) !!}, h: {!! json_encode(__('admin.shell.ai.cmd_plan_hint')) !!}, i: {!! json_encode($aiMenuIcons['plan'] ?? '') !!} },
                sql: { t: {!! json_encode(__('admin.shell.ai.cmd_sql')) !!}, h: {!! json_encode(__('admin.shell.ai.cmd_sql_hint')) !!}, i: {!! json_encode($aiMenuIcons['sql'] ?? '') !!} },
                perf: { t: {!! json_encode(__('admin.shell.ai.cmd_perf')) !!}, h: {!! json_encode(__('admin.shell.ai.cmd_perf_hint')) !!}, i: {!! json_encode($aiMenuIcons['perf'] ?? '') !!} },
                logs: { t: {!! json_encode(__('admin.shell.ai.cmd_logs')) !!}, h: {!! json_encode(__('admin.shell.ai.cmd_logs_hint')) !!}, i: {!! json_encode($aiMenuIcons['logs'] ?? '') !!} },
                module: { t: {!! json_encode(__('admin.shell.ai.cmd_module')) !!}, h: {!! json_encode(__('admin.shell.ai.cmd_module_hint')) !!}, i: {!! json_encode($aiMenuIcons['module'] ?? '') !!} }
            },
            mentionIcon: {!! json_encode($aiMenuIcons['mention'] ?? '') !!},
            cardIcons: {!! json_encode($aiCardIcons ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!},
            state: {
                pending: {!! json_encode(__('admin.shell.ai.state.pending')) !!},
                running: {!! json_encode(__('admin.shell.ai.state.running')) !!},
                await: {!! json_encode(__('admin.shell.ai.state.await')) !!},
                done: {!! json_encode(__('admin.shell.ai.state.done')) !!},
                error: {!! json_encode(__('admin.shell.ai.state.error')) !!},
                denied: {!! json_encode(__('admin.shell.ai.state.denied')) !!}
            },
            section: {
                output: {!! json_encode(__('admin.shell.ai.section.output')) !!},
                diff: {!! json_encode(__('admin.shell.ai.section.diff')) !!},
                error: {!! json_encode(__('admin.shell.ai.section.error')) !!},
                details: {!! json_encode(__('admin.shell.ai.section.details')) !!}
            },
            errNet: {!! json_encode(__('admin.shell.ai.err_net')) !!},
            retryNow: {!! json_encode(__('admin.shell.ai.retry_now')) !!},
            errDetails: {!! json_encode(__('admin.shell.ai.err_details')) !!},
            run: {
                working: {!! json_encode(__('admin.shell.ai.run.working')) !!},
                queued: {!! json_encode(__('admin.shell.ai.run.queued')) !!},
                done: {!! json_encode(__('admin.shell.ai.run.done')) !!},
                failed: {!! json_encode(__('admin.shell.ai.run.failed')) !!},
                retrying: {!! json_encode(__('admin.shell.ai.run.retrying')) !!},
                retryIn: {!! json_encode(__('admin.shell.ai.run.retry_in')) !!},
                retryNow: {!! json_encode(__('admin.shell.ai.run.retry_now')) !!},
                background: {!! json_encode(__('admin.shell.ai.run.background')) !!},
                attach: {!! json_encode(__('admin.shell.ai.run.attach')) !!},
                stalled: {!! json_encode(__('admin.shell.ai.run.stalled')) !!},
                activeOne: {!! json_encode(__('admin.shell.ai.run.active_one')) !!},
                activeMany: {!! json_encode(__('admin.shell.ai.run.active_many')) !!},
                activeTitle: {!! json_encode(__('admin.shell.ai.run.active_title')) !!}
            },
            agentTitle: {!! json_encode(__('admin.shell.ai.agent_title')) !!},
            runElapsed: {!! json_encode(__('admin.shell.ai.run_elapsed')) !!},
            workTime: {!! json_encode(__('admin.shell.ai.work_time')) !!},
            stepForms: {!! json_encode(__('admin.shell.ai.step_forms')) !!},
            min: {!! json_encode(__('admin.shell.ai.min')) !!},
            wait: {
                caption: {!! json_encode(__('admin.shell.ai.wait.caption')) !!},
                close: {!! json_encode(__('admin.shell.ai.wait.close')) !!}
            },
            limit: {
                title: {!! json_encode(__('admin.shell.ai.limit_title')) !!},
                lead: {!! json_encode(__('admin.shell.ai.limit_lead')) !!},
                action: {!! json_encode(__('admin.shell.ai.limit_continue')) !!},
                prompt: {!! json_encode(__('admin.shell.ai.limit_prompt')) !!},
                timeTitle: {!! json_encode(__('admin.shell.ai.limit_time_title')) !!},
                timeLead: {!! json_encode(__('admin.shell.ai.limit_time_lead')) !!},
                quotaTitle: {!! json_encode(__('admin.shell.ai.limit_quota_title')) !!},
                quotaLead: {!! json_encode(__('admin.shell.ai.limit_quota_lead')) !!},
                rateTitle: {!! json_encode(__('admin.shell.ai.limit_rate_title')) !!},
                rateLead: {!! json_encode(__('admin.shell.ai.limit_rate_lead')) !!},
                pausedTitle: {!! json_encode(__('admin.shell.ai.limit_paused_title')) !!},
                pausedLead: {!! json_encode(__('admin.shell.ai.limit_paused_lead')) !!},
                stoppedTitle: {!! json_encode(__('admin.shell.ai.limit_stopped_title')) !!},
                stoppedLead: {!! json_encode(__('admin.shell.ai.limit_stopped_lead')) !!}
            },
            widgetOf: {!! json_encode(__('admin.shell.ai.widget_of')) !!},
            widgetFilter: {!! json_encode(__('admin.shell.ai.widget_filter')) !!},
            widgetAll: {!! json_encode(__('admin.shell.ai.widget_all')) !!},
            workRunning: {!! json_encode(__('admin.shell.ai.work_running')) !!},
            workDone: {!! json_encode(__('admin.shell.ai.work_done')) !!},
            attachRemove: {!! json_encode(__('admin.shell.ai.attach_remove')) !!},
            attachTooBig: {!! json_encode(__('admin.shell.ai.attach_too_big')) !!},
            attachOnlyImages: {!! json_encode(__('admin.shell.ai.attach_only_images')) !!},
            aside: {
                running: {!! json_encode(__('admin.shell.ai.aside.running')) !!},
                done: {!! json_encode(__('admin.shell.ai.aside.done')) !!},
                failed: {!! json_encode(__('admin.shell.ai.aside.failed')) !!},
                open: {!! json_encode(__('admin.shell.ai.aside.open')) !!},
                artifact: {!! json_encode(__('admin.shell.ai.aside.artifact')) !!}
            },
            sched: {
                empty: {!! json_encode(__('admin.shell.ai.sched.empty')) !!},
                runNow: {!! json_encode(__('admin.shell.ai.sched.run_now')) !!},
                remove: {!! json_encode(__('admin.shell.ai.sched.delete')) !!},
                removeAsk: {!! json_encode(__('admin.shell.ai.sched.delete_ask')) !!},
                edit: {!! json_encode(__('admin.shell.ai.sched.edit')) !!},
                update: {!! json_encode(__('admin.shell.ai.sched.update')) !!},
                save: {!! json_encode(__('admin.shell.ai.sched.save')) !!},
                enable: {!! json_encode(__('admin.shell.ai.sched.enable')) !!},
                disable: {!! json_encode(__('admin.shell.ai.sched.disable')) !!},
                next: {!! json_encode(__('admin.shell.ai.sched.next')) !!},
                never: {!! json_encode(__('admin.shell.ai.sched.never')) !!},
                open: {!! json_encode(__('admin.shell.ai.sched.open')) !!},
                error: {!! json_encode(__('admin.shell.ai.sched.error')) !!},
                promptRequired: {!! json_encode(__('admin.shell.ai.sched.prompt_required')) !!},
                hourly: {!! json_encode(__('admin.shell.ai.sched.freq_hourly')) !!},
                daily: {!! json_encode(__('admin.shell.ai.sched.freq_daily')) !!},
                weekly: {!! json_encode(__('admin.shell.ai.sched.freq_weekly')) !!}
            },
            queuePlaceholder: {!! json_encode(__('admin.shell.ai.queue_placeholder')) !!},
            queueAdd: {!! json_encode(__('admin.shell.ai.queue_add')) !!},
            queueSendNow: {!! json_encode(__('admin.shell.ai.queue_send_now')) !!},
            queueRemove: {!! json_encode(__('admin.shell.ai.queue_remove')) !!},
            variantPrev: {!! json_encode(__('admin.shell.ai.variant_prev')) !!},
            variantNext: {!! json_encode(__('admin.shell.ai.variant_next')) !!},
            noDialogs: {!! json_encode(__('admin.shell.ai.no_dialogs')) !!},
            tasksTitle: {!! json_encode(__('admin.shell.ai.tasks_title')) !!},
            planDemo: {!! json_encode(__('admin.shell.ai.plan_demo')) !!},
            planInvalid: {!! json_encode(__('admin.shell.ai.plan_invalid')) !!},
            planPromo: {!! json_encode(__('admin.shell.ai.plan_promo')) !!},
            planPromoInvalid: {!! json_encode(__('admin.shell.ai.plan_promo_invalid')) !!},
            planSettings: {!! json_encode(__('admin.shell.ai.plan_settings')) !!},
            planSubscribe: {!! json_encode(__('admin.shell.ai.plan_subscribe')) !!},
            planManage: {!! json_encode(__('admin.shell.ai.plan_manage')) !!},
            planNone: {!! json_encode(__('admin.shell.ai.plan_none')) !!},
            planRenews: {!! json_encode(__('admin.shell.ai.plan_renews')) !!},
            planExpires: {!! json_encode(__('admin.shell.ai.plan_expires')) !!},
            planPastDue: {!! json_encode(__('admin.shell.ai.plan_past_due')) !!},
            planCanceled: {!! json_encode(__('admin.shell.ai.plan_canceled')) !!},
            paywallLead: {!! json_encode(($aiOffer ?? \Flute\Core\Ai\AiOffer::Subscribe)->text()) !!},
            planLimitOver: {!! json_encode(__('admin.shell.ai.limit_over')) !!},
            planUpgrade: {!! json_encode(__('admin.shell.ai.plan_upgrade')) !!},
            planTopup: {!! json_encode(__('admin.shell.ai.plan_topup')) !!},
            planChange: {!! json_encode(__('admin.shell.ai.plan_change')) !!},
            planWarn: {!! json_encode(__('admin.shell.ai.plan_warn')) !!},
            planUsageTip: {!! json_encode(__('admin.shell.ai.plan_usage_tip')) !!},
            planPaused: {!! json_encode(__('admin.shell.ai.plan_paused')) !!},
            planResets: {!! json_encode(__('admin.shell.ai.plan_resets')) !!},
            planEstimate: {!! json_encode(__('admin.shell.ai.plan_estimate')) !!},
            planPages: {!! json_encode(__('admin.shell.ai.plan_pages')) !!},
            planTasks: {!! json_encode(__('admin.shell.ai.plan_tasks')) !!},
            errFrozen: {!! json_encode(__('admin.shell.ai.err_frozen')) !!},
            errPlan: {!! json_encode(__('admin.shell.ai.err_plan')) !!},
            errUnavailable: {!! json_encode(__('admin.shell.ai.err_unavailable')) !!},
            compacted: {!! json_encode(__('admin.shell.ai.compacted')) !!},
            toolInterrupted: {!! json_encode(__('admin.shell.ai.tool_interrupted')) !!},
            elevationRefused: {!! json_encode(__('admin.shell.ai.elevation_refused', ['full' => __('admin.shell.ai.composer.access_full'), 'approve' => __('admin.shell.ai.composer.access_approve')])) !!},
            selExplain: {!! json_encode(__('admin.shell.ai.sel_explain')) !!},
            selExplainP: {!! json_encode(__('admin.shell.ai.sel_explain_p')) !!},
            selHowto: {!! json_encode(__('admin.shell.ai.sel_howto')) !!},
            selHowtoP: {!! json_encode(__('admin.shell.ai.sel_howto_p')) !!},
            selFind: {!! json_encode(__('admin.shell.ai.sel_find')) !!},
            selFindP: {!! json_encode(__('admin.shell.ai.sel_find_p')) !!},
            selQuote: {!! json_encode(__('admin.shell.ai.sel_quote')) !!},
            questionPlaceholder: {!! json_encode(__('admin.shell.ai.question_placeholder')) !!},
            questionSend: {!! json_encode(__('admin.shell.ai.question_send')) !!},
            dialogsNone: {!! json_encode(__('admin.shell.ai.dialogs_none')) !!},
            deleteAsk: {!! json_encode(__('admin.shell.ai.delete_ask')) !!},
            deleteYes: {!! json_encode(__('admin.shell.ai.delete_yes')) !!},
            deleteNo: {!! json_encode(__('admin.shell.ai.delete_no')) !!},
            deleteLabel: {!! json_encode(__('admin.shell.ai.delete')) !!},
            groups: {
                pinned: {!! json_encode(__('admin.shell.ai.group_pinned')) !!},
                today: {!! json_encode(__('admin.shell.ai.group_today')) !!},
                yesterday: {!! json_encode(__('admin.shell.ai.group_yesterday')) !!},
                week: {!! json_encode(__('admin.shell.ai.group_week')) !!},
                older: {!! json_encode(__('admin.shell.ai.group_older')) !!}
            },
            planSafe: {!! json_encode(__('admin.shell.ai.plan_safe')) !!},
            greet: {
                morning: {!! json_encode(__('admin.shell.ai.greeting_morning')) !!},
                day: {!! json_encode(__('admin.shell.ai.greeting_day')) !!},
                evening: {!! json_encode(__('admin.shell.ai.greeting_evening')) !!},
                night: {!! json_encode(__('admin.shell.ai.greeting_night')) !!}
            }
        };
