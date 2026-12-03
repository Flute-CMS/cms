@php
    /**
     * Swapped (outerHTML) by the runtime's flute:component.replace op after each
     * send, so the root element MUST keep id="server-rcon-output" for the next
     * swap to target it again.
     *
     * @var string|null $command  the command that was sent (null = idle state)
     * @var string|null $response decoded RCON response text
     * @var bool        $error    whether the send failed
     */
    $command  = $command  ?? null;
    $response = $response ?? null;
    $error    = $error    ?? false;
@endphp
<div id="server-rcon-output" class="flute-rcon-output" data-flute-component="server-rcon-output">
    @if($command === null)
        <p class="flute-rcon-output__idle">{{ __('admin-server.rcon.empty') }}</p>
    @else
        <div class="flute-rcon-output__entry @if($error) flute-rcon-output__entry--error @endif">
            <div class="flute-rcon-output__command">
                <x-icon path="sl.linear.command" />
                <code>{{ $command }}</code>
            </div>
            <pre class="flute-rcon-output__response">{{ $response !== null && $response !== '' ? $response : __('admin-server.rcon.no_output') }}</pre>
        </div>
    @endif
</div>
