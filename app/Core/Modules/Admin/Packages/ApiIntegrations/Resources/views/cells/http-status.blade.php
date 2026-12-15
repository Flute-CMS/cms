@php
    $code = is_numeric($value ?? null) ? (int) $value : null;
    $failed = (int) ($row['failureCount'] ?? 0) > 0;
    $hint = match (true) {
        $code === null => $failed ? 'no_response' : null,
        in_array($code, [401, 403, 404, 405, 410, 413, 429], true) => (string) $code,
        $code >= 200 && $code < 300 => '2xx',
        $code >= 300 && $code < 400 => '3xx',
        $code >= 400 && $code < 500 => '4xx',
        default => '5xx',
    };
    [$tone, $short] = match (true) {
        $code === null => ['danger', 'no_response'],
        $code < 300 => ['success', 'ok'],
        $code < 400 => ['warning', 'redirect'],
        $code < 500 => ['danger', 'rejected'],
        default => ['danger', 'server_error'],
    };
@endphp
@if($hint === null)
    <span class="flute-cell-muted">&mdash;</span>
@else
    {{-- No status code: the transport error is the only clue to what went wrong. --}}
    <span
        class="flute-badge flute-badge--{{ $tone }}"
        data-tooltip="{{ $code === null && !empty($row['lastError']) ? $row['lastError'] : \Illuminate\Support\Str::ucfirst((string) __('admin-api-integrations.webhooks.http.' . $hint)) }}"
    >{{ __('admin-api-integrations.webhooks.http_short.' . $short) }}@if($code !== null) ({{ $code }})@endif</span>
@endif
