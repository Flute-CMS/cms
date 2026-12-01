@php /** @var int $count */ @endphp
{{-- Refetched as ?_fragment=broadcast-count whenever the audience changes (broadcast.js). --}}
<p class="broadcast-note @if($count === 0) broadcast-note--warn @endif" data-flute-component="broadcast-count" aria-live="polite">
    <span>{{ $count === 0
        ? __('admin-notifications.broadcast.no_recipients')
        : __('admin-notifications.wizard.audience.count', ['people' => trans_choice('admin-notifications.wizard.audience.people', $count, ['count' => $count])]) }}</span>
</p>
<script src="@at('Core/Modules/Admin/Packages/NotificationTemplates/Resources/assets/js/broadcast.js', true)" defer @nonce></script>
