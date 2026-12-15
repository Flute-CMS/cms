@php
    /**
     * @var string $title @var string $content @var string $icon
     * @var list<array<string, string>> $buttons @var list<array{name: string, description: string}> $variables
     */
@endphp
<div class="notif-panel" data-notif-editor data-form="notification-template-form">
    <section class="email-panel__card">
        <h2 class="email-panel__title">{{ __('admin-notifications.preview.title') }}</h2>
        <p class="email-panel__hint">{{ __('admin-notifications.preview.hint') }}</p>
        @include('admin-emails::partials.notif-preview', [
            'title' => $title,
            'content' => $content,
            'icon' => $icon,
            'labels' => array_column($variables, 'description', 'name'),
            'buttons' => array_values(array_filter($buttons, static fn(array $b): bool => ($b['label'] ?? '') !== '')),
        ])
    </section>

    <section class="email-panel__card">
        <h2 class="email-panel__title">{{ __('admin-notifications.blocks.variables') }}</h2>
        @if($variables === [])
            <p class="email-panel__hint">{{ __('admin-notifications.hints.no_variables') }}</p>
        @else
            <p class="email-panel__hint">{{ __('admin-notifications.preview.variables_hint') }}</p>
            <ul class="email-vars">
                @foreach($variables as $var)
                    <li>
                        <button type="button" class="email-vars__chip" data-notif-var="{{ $var['name'] }}">
                            <code class="email-vars__name">{{ '{' . $var['name'] . '}' }}</code>
                            <span class="email-vars__desc">{{ $var['description'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
<script src="@at('Core/Modules/Admin/Packages/NotificationTemplates/Resources/assets/js/notification-editor.js', true)" defer @nonce></script>
