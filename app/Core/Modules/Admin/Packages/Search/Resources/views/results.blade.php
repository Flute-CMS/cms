@forelse ($groups as $group)
    <div class="search-group" data-group="{{ $group['key'] }}">
        <div class="search-group__header">
            <span class="search-group__title">{{ $group['label'] }}</span>
        </div>
        <ul class="search-group__list">
            @foreach ($group['items'] as $result)
                @include('admin-search::row', ['result' => $result, 'query' => $query])
            @endforeach
        </ul>
    </div>
@empty
    <div class="search-no-results">
        <p>{{ $query === '' ? __('search.scope_empty') : __('search.no_results_for', ['query' => $query]) }}</p>
        <span>{{ __('search.try_different') }}</span>
    </div>
@endforelse
