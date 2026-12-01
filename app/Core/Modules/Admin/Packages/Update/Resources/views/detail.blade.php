@php
    /** @var array<string, mixed> $row */
    /** @var string $channelLabel */
    $type = (string) ($row['type'] ?? '');
    $name = (string) ($row['name'] ?? '');
    $id = (string) ($row['id'] ?? '');
    $current = trim((string) ($row['current'] ?? ''));
    $available = trim((string) ($row['available'] ?? ''));
    $changelog = (string) ($row['changelog'] ?? '');
    $history = (array) ($row['history'] ?? []);
    $blocked = !empty($row['updates_blocked']);
    $tags = (array) ($row['tags'] ?? []);

    $typeLabel = match ($type) {
        'cms' => 'admin-update.cms_update',
        'module' => 'admin-update.module_update',
        'theme' => 'admin-update.theme_update',
        default => 'admin-update.update',
    };
@endphp
<div class="up-detail">
    <header class="up-detail__hero">
        <div class="up-detail__jump">
            @if($current !== '')
                <span class="up-detail__from">{{ $current }}</span>
                <x-icon path="sl.linear.arrow-right" />
            @endif
            <span class="up-detail__to">{{ $available !== '' ? $available : __('def.unknown') }}</span>
        </div>

        <p class="up-detail__meta">
            <span>{{ __($typeLabel) }}</span>
            @if(!empty($row['release_date']))
                <span class="up-dot" aria-hidden="true"></span>
                <span>{{ $row['release_date'] }}</span>
            @endif
            <span class="up-dot" aria-hidden="true"></span>
            <span>{{ __('admin-update.update_channel') }}: {{ $channelLabel }}</span>
        </p>

        {{-- Only the tag kinds this UI has wording for: the API also ships raw
             English labels, which would land untranslated next to the copy. --}}
        @php
            $knownTags = array_values(array_filter(
                $tags,
                static fn(array $tag): bool => in_array(
                    (string) ($tag['type'] ?? ''),
                    ['feature', 'fix', 'security', 'performance', 'improvement'],
                    true,
                ),
            ));
        @endphp
        @if($knownTags !== [])
            <div class="up-detail__tags">
                @foreach($knownTags as $tag)
                    <span class="up-tag up-tag--{{ $tag['type'] }}">{{ __('admin-update.' . $tag['type']) }}</span>
                @endforeach
            </div>
        @endif
    </header>

    @if($blocked)
        <p class="up-detail__warning">
            <x-icon path="sl.linear.danger-circle" />
            <span>{{ __('admin-update.updates_blocked_hint') }}</span>
        </p>
    @endif

    <section class="up-detail__block">
        <p class="up-detail__block-title">
            <x-icon path="sl.linear.magic-stick-3" />
            {{ __('admin-update.whats_new', ['version' => $available !== '' ? $available : $name]) }}
        </p>
        @if($changelog !== '')
            <div class="up-detail__prose up-detail__prose--lead">{!! $changelog !!}</div>
        @else
            <p class="up-detail__muted">{{ __('admin-update.no_changelog') }}</p>
        @endif
    </section>

    @if($history !== [])
        <section class="up-detail__block">
            <p class="up-detail__block-title">
                <x-icon path="sl.linear.history" />
                {{ __('admin-update.version_history') }}
            </p>
            <ol class="up-timeline">
                @foreach($history as $release)
                    <li class="up-timeline__item">
                        <span class="up-timeline__dot" aria-hidden="true"></span>
                        <div class="up-timeline__head">
                            <span class="up-timeline__ver">{{ $release['version'] ?? '—' }}</span>
                            @if(!empty($release['release_date']))
                                <span class="up-timeline__date">{{ $release['release_date'] }}</span>
                            @endif
                        </div>
                        @if(!empty($release['changelog']))
                            <div class="up-detail__prose">{!! $release['changelog'] !!}</div>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
