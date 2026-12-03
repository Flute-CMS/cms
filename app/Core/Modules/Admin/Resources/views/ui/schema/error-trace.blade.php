@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $frames = (array) $component->getProp('frames', []);
@endphp
<div class="flute-trace" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @forelse($frames as $frame)
        @php
            $file = (string) ($frame['file'] ?? '');
            $line = (int) ($frame['line'] ?? 0);
            $normalized = str_replace('\\', '/', $file);
            $parts = $normalized === '' ? [] : explode('/', $normalized);
            $fileName = $parts === [] ? '' : (string) end($parts);
            $dir = count($parts) > 1 ? implode('/', array_slice($parts, -3, 2)) : '';
        @endphp
        <div class="flute-trace__frame @if(!empty($frame['vendor'])) flute-trace__frame--vendor @endif">
            <span class="flute-trace__index">{{ $frame['index'] ?? '' }}</span>
            <div class="flute-trace__body">
                <span class="flute-trace__call">{{ $frame['call'] ?? '' }}</span>
                @if($fileName !== '')
                    <span class="flute-trace__file">
                        @if($dir !== '')<span class="flute-trace__dir">{{ $dir }}/</span>@endif
                        <span class="flute-trace__name">{{ $fileName }}</span>
                        @if($line > 0)<span class="flute-trace__line">:{{ $line }}</span>@endif
                    </span>
                @endif
            </div>
            @if(empty($frame['vendor']))
                <span class="flute-trace__tag">{{ __('admin-diagnostics.detail.app_frame') }}</span>
            @endif
        </div>
    @empty
        <p class="flute-trace__empty">{{ __('admin-diagnostics.detail.no_trace') }}</p>
    @endforelse
</div>
