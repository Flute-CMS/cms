@php
    use Flute\Admin\Packages\AboutSystem\Helpers\AboutSystemHelper;

    /** @var array<string, array{bytes:int, files:int, capped:bool}> $storage */
    /** @var int $totalBytes */
    $hue = static function (string $label): string {
        return match (str_replace(['-cache', '-stale'], '', $label)) {
            'css' => 'css',
            'js' => 'js',
            'blade-views' => 'views',
            'logs' => 'logs',
            default => 'app',
        };
    };

    // The FrankenPHP bytecode folder only means something where FrankenPHP ran.
    $rows = array_filter($storage, static fn ($info, $label) => $label !== 'serve-opcache' || (int) $info['bytes'] > 0, ARRAY_FILTER_USE_BOTH);
    uasort($rows, static fn ($a, $b) => (int) $b['bytes'] <=> (int) $a['bytes']);
@endphp
<div class="flute-about-storage">
    <div class="flute-about-storage__bar" role="img" aria-label="{{ __('admin-about-system.storage.title') }}">
        @if($totalBytes <= 0)
            <i class="flute-about-storage__seg is-empty" style="--seg-pct: 100%"></i>
        @else
            @foreach($rows as $label => $info)
                @php $pct = ((int) $info['bytes'] / $totalBytes) * 100; @endphp
                @if($pct >= 0.4)
                    <i
                        class="flute-about-storage__seg is-{{ $hue($label) }} {{ str_contains($label, 'stale') ? 'is-stale' : '' }}"
                        style="--seg-pct: {{ round($pct, 2) }}%"
                        data-tooltip="{{ __('admin-about-system.storage.items.' . $label) }} · {{ AboutSystemHelper::formatBytes((int) $info['bytes'], 1) }}"
                    ></i>
                @endif
            @endforeach
        @endif
    </div>

    <ul class="flute-about-storage__legend">
        @foreach($rows as $label => $info)
            @php
                $bytes = (int) $info['bytes'];
                $pct = $totalBytes > 0 ? ($bytes / $totalBytes) * 100 : 0;
            @endphp
            <li class="flute-about-storage__row {{ $bytes <= 0 ? 'is-empty' : '' }}">
                <i class="flute-about-storage__dot is-{{ $hue($label) }} {{ str_contains($label, 'stale') ? 'is-stale' : '' }}"></i>
                <span class="flute-about-storage__name">{{ __('admin-about-system.storage.items.' . $label) }}</span>
                <span class="flute-about-storage__meta">
                    @if($bytes <= 0)
                        {{ __('admin-about-system.storage.empty_item') }}
                    @else
                        {{ __('admin-about-system.storage.files', ['count' => (int) $info['files']]) }} · {{ round($pct) }}%
                    @endif
                </span>
                <span class="flute-about-storage__size">
                    {{ AboutSystemHelper::formatBytes($bytes, 1) }}{{ $info['capped'] ? '+' : '' }}
                </span>
            </li>
        @endforeach
    </ul>
</div>
