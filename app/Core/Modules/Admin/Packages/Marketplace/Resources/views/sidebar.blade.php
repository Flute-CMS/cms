@php
    /** @var list<array<string, mixed>> $groups */
@endphp
{{-- Plain /admin links: the shell boosts them into a #screen-container swap, so
     the rail re-renders with the new active state (a table-only swap would not). --}}
<aside class="mp-rail">
    @foreach($groups as $group)
        <nav class="mp-rail__group">
            <p class="mp-rail__title">{{ __($group['title']) }}</p>
            @foreach($group['items'] as $item)
                <a
                    class="mp-rail__item @if($item['active']) is-active @endif"
                    href="{{ $item['href'] }}"
                    @if($item['active']) aria-current="page" @endif
                >
                    @if($item['icon'])
                        <x-icon :path="$item['icon']" />
                    @endif
                    <span class="mp-rail__label">{{ __($item['label']) }}</span>
                    @if($item['count'] !== null)
                        <span class="mp-rail__count">{{ $item['count'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    @endforeach
</aside>
@include('admin-marketplace::script')
