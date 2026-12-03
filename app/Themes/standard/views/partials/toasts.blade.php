@php
    $toasts = app(\Flute\Core\Services\ToastService::class)->getToasts();
@endphp

@if (!empty($toasts))
    {{-- _once keeps an htmx history restore from replaying queued toasts. --}}
    <script @nonce>
        (function (list, batch) {
            var queue = (window.__fluteToasts = window.__fluteToasts || []);
            list.forEach(function (toast, i) { toast._once = batch + ':' + i; queue.push(toast); });
        })(@json($toasts), @json(bin2hex(random_bytes(6))));
    </script>
@endif
