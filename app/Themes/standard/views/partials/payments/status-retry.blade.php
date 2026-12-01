@php $retryType = $retryType ?? 'secondary'; @endphp
@if (config('lk.only_modal'))
    <x-button :type="$retryType" size="large" data-modal-open="lk-modal">{{ $label }}</x-button>
@else
    <x-button :type="$retryType" size="large" href="{{ url('/lk') }}">{{ $label }}</x-button>
@endif
