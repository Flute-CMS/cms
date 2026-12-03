@props(['href', 'newTab' => false])
{{-- A menu link; the balance page goes through the top-up trigger, since under a modal-only top-up GET /lk is not a page. --}}
@if (parse_url((string) $href, PHP_URL_PATH) !== parse_url((string) url('/lk'), PHP_URL_PATH))
    <a href="{!! e($href, false) !!}" @if ($newTab) target="_blank" rel="noopener" @endif {{ $attributes }}>{{ $slot }}</a>
@elseif (payments()->isTopUpAvailable())
    <x-topup {{ $attributes }}>{{ $slot }}</x-topup>
@endif
