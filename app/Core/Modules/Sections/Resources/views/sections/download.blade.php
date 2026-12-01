{{-- Members-only shows guests a sign-in prompt instead of the file. --}}
@php
    $members = ($settings['audience'] ?? 'all') === 'users';
    $guest = user()->getCurrentUser() === null;
    $bytes = (int) ($data['size'] ?? 0);
    $size = $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
@endphp
<div class="fs-download__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'download'])
    @if (empty($data['link']))
        <p class="fs-download__empty" data-fs-slot="items">{{ __('sections.catalog.download.empty') }}</p>
    @else
        <div class="fs-download__file" data-fs-slot="card">
            <x-icon path="sl.linear.file-download" aria-hidden="true" />
            <span class="fs-download__name">{{ $data['name'] }}</span>
            <span class="fs-download__size">{{ $size }}</span>
            @if ($members && $guest)
                <a class="button button--secondary" href="{{ route('login') }}">{{ __('sections.catalog.download.sign_in') }}</a>
            @else
                <a class="button button--primary" href="{{ $data['link'] }}" download rel="nofollow">{{ ($settings['button'] ?? '') !== '' ? $settings['button'] : __('sections.catalog.download.button_default') }}</a>
            @endif
        </div>
    @endif
</div>
