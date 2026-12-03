@php
    /** @var string $id */
    /** @var array<string, mixed>|null $progress */
    /** @var string $poll */
    $running = ($progress['state'] ?? null) === \Flute\Core\Discussion\Stickers\TelegramStickerImport::RUNNING;
    $total = max(0, (int) ($progress['total'] ?? 0));
    $done = min($total, max(0, (int) ($progress['done'] ?? 0)));
@endphp
<div class="stk-progress" data-flute-component="{{ $id }}"
    @if($running)
        hx-get="{{ $poll }}" hx-trigger="every 2s" hx-swap="outerHTML" hx-select="[data-flute-component='{{ $id }}']"
    @else
        data-sticker-import-finish
    @endif
>
    <p class="stk-progress__title">{{ __('admin-stickers.import.running', [':title' => (string) ($progress['title'] ?? '')]) }}</p>
    <div class="stk-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}"
        aria-label="{{ __('admin-stickers.import.progress_label') }}">
        <span class="stk-progress__fill" style="--stk-progress: {{ $total > 0 ? round($done / $total, 4) : 0 }};"></span>
    </div>
    <p class="stk-progress__count">{{ __('admin-stickers.import.count', [':done' => $done, ':total' => $total]) }}</p>
</div>
