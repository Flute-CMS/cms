<style>
    @foreach ($palette as $scheme => $vars)
        .ann-preview__frame[data-scheme="{{ $scheme }}"] {
            @foreach ($vars as $var => $value)
                {{ $var }}: {!! $value !!};
            @endforeach
        }
    @endforeach
</style>
<div class="ann-preview" data-ann-preview data-units='@json($units)'
    data-template="{{ __('announcements.countdown.in') }}" data-offset="{{ $offset }}" data-base="{{ url('/') }}"
    data-sample="{{ __('admin-announcements.preview.sample') }}" data-close="{{ __('announcements.dismiss') }}">
    @foreach (['light', 'dark'] as $scheme)
        <figure class="ann-preview__frame" data-scheme="{{ $scheme }}">
            <figcaption class="ann-preview__caption">{{ __('admin-announcements.preview.' . $scheme) }}</figcaption>
            <div class="ann-preview__page">
                <div class="ann-preview__slot" data-ann-slot>
                    @if ($a['type'] === 'bar')
                        @include('announcements::bar', ['a' => $a, 'preview' => true])
                    @else
                        @include('admin-announcements::preview-popup', ['a' => $a])
                    @endif
                </div>
                <div class="ann-preview__lines" aria-hidden="true"><span></span><span></span><span></span></div>
            </div>
        </figure>
    @endforeach
    <p class="ann-preview__hint">{{ __('admin-announcements.preview.hint') }}</p>
</div>
<script src="@at('Core/Modules/Admin/Packages/Announcements/Resources/assets/js/preview.js', true)" defer @nonce></script>
