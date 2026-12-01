@php
    $toasts = app(\Flute\Core\Services\ToastService::class)->getToasts();
@endphp

@if (!empty($toasts))
    {{-- Queued for the kit: toast.js flushes window.__fluteToasts. _once stops an htmx history restore replaying them. --}}
    <script @nonce>
        (function (list, batch) {
            var queue = (window.__fluteToasts = window.__fluteToasts || []);
            list.forEach(function (toast, i) { toast._once = batch + ':' + i; queue.push(toast); });
        })(@json($toasts), @json(bin2hex(random_bytes(6))));
    </script>
@endif
