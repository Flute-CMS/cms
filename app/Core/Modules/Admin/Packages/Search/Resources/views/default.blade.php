{{-- Empty palette. "Recent" is prepended by admin-palette.js (it lives in the browser). --}}
@if (count($suggestions) > 0)
    <div class="search-group" data-group="suggested">
        <div class="search-group__header">
            <span class="search-group__title">{{ __('search.suggestions') }}</span>
        </div>
        <ul class="search-group__list">
            @foreach ($suggestions as $item)
                <li class="search-result-item">
                    <a href="{{ $item['url'] }}">
                        <span class="search-result-item__icon"><x-icon :path="$item['icon'] ?? 'sl.linear.widget-4'" /></span>
                        <span class="search-result-item__content">
                            <span class="search-result-item__title">{{ $item['title'] }}</span>
                        </span>
                        <span class="search-result-item__hint">{{ $item['section'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
@endif

@if (count($actions) > 0)
    <div class="search-group" data-group="actions">
        <div class="search-group__header">
            <span class="search-group__title">{{ __('search.category_actions') }}</span>
        </div>
        <ul class="search-group__list">
            @foreach ($actions as $result)
                @include('admin-search::row', ['result' => $result, 'query' => ''])
            @endforeach
        </ul>
    </div>
@endif

<div class="search-group" data-group="scopes">
    <div class="search-group__header">
        <span class="search-group__title">{{ __('search.scopes') }}</span>
    </div>
    <ul class="search-group__list">
        @foreach ($scopes as $scope)
            <li class="search-result-item">
                <a data-search-tip="{{ $scope['prefix'] }}" role="button" tabindex="-1">
                    <span class="search-result-item__icon search-result-item__icon--key"><kbd>{{ $scope['prefix'] }}</kbd></span>
                    <span class="search-result-item__content">
                        <span class="search-result-item__title">{{ $scope['label'] }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</div>
