@php
    /** @var array<string, mixed> $row */
    $cta = \Flute\Admin\Packages\Marketplace\Support\ProductActions::primary($row);
    $paid = !empty($row['isPaid']);
    $guide = \Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException::DOCS_URL;
@endphp
<article class="mp-card">
    <span class="mp-card__shot">
        <span class="mp-card__word" aria-hidden="true">{{ $row['name'] }}</span>
        @if(!empty($row['cover']))
            <img src="{{ $row['cover'] }}" alt="" loading="lazy" decoding="async" data-img-error="remove">
        @endif
    </span>

    <div class="mp-card__copy">
        <p class="mp-card__title">
            <a class="mp-card__name" href="{{ $row['url'] }}">{{ $row['name'] }}</a>
            @include('admin-marketplace::partials.state', ['row' => $row])
        </p>
        @if(($row['state'] ?? '') === 'failed')
            <p class="mp-card__desc mp-card__desc--error" role="alert">{{ __('admin-marketplace.messages.install_failed_reason', ['reason' => $row['installError'] ?? '']) }}</p>
            @if(!empty($row['installHelp']))
                <a class="mp-card__guide" href="{{ $guide }}" target="_blank" rel="noopener noreferrer">{{ __('admin-marketplace.ioncube.install_guide') }}</a>
            @endif
        @elseif(!empty($row['incompatible']))
            <p class="mp-card__desc mp-card__desc--full">{{ __(!empty($row['ioncubeWorker']) ? 'admin-marketplace.ioncube.worker' : 'admin-marketplace.ioncube.item_text') }}</p>
            <a class="mp-card__guide" href="{{ $guide }}" target="_blank" rel="noopener noreferrer">{{ __('admin-marketplace.ioncube.install_guide') }}</a>
        @else
            <p class="mp-card__desc">{{ $row['shortDescription'] ?: __('admin-marketplace.messages.no_description') }}</p>
        @endif
    </div>

    <div class="mp-card__foot">
        <span @class(['mp-card__price', 'is-paid' => $paid && empty($row['owned'])])>
            {{ match (true) {
                !$paid => __('admin-marketplace.labels.free'),
                !empty($row['subscribed']) => __('admin-marketplace.labels.subscribed'),
                !empty($row['owned']) => __('admin-marketplace.labels.owned'),
                $row['price'] !== '' => $row['price'],
                default => __('admin-marketplace.labels.paid'),
            } }}
        </span>
        @include('admin-marketplace::partials.cta', ['cta' => $cta, 'size' => 'small', 'row' => $row])
    </div>
</article>
