@if (!empty(footer()->all()))
    @foreach (footer()->all() as $key => $item)
        <div class="footer__col" itemscope itemtype="https://schema.org/SiteNavigationElement">
            <h6 class="footer__title">
                @if (isset($item['url']) && !empty($item['url']))
                    <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif
                        itemprop="name">
                        @if (isset($item['icon']) && !empty($item['icon']))
                            <x-icon path="{{ $item['icon'] }}" aria-hidden="true" />
                        @endif
                        {{ transValue($item['title']) }}
                    </a>
                @else
                    <span itemprop="name">
                        @if (isset($item['icon']) && !empty($item['icon']))
                            <x-icon path="{{ $item['icon'] }}" aria-hidden="true" />
                        @endif
                        {{ transValue($item['title']) }}
                    </span>
                @endif
            </h6>

            <nav aria-label="{{ strip_tags(transValue($item['title'])) }}">
                <ul class="footer__items">
                    @foreach ($item['children'] as $child_item)
                        <li class="footer__items-item" itemprop="itemListElement" itemscope
                            itemtype="https://schema.org/SiteNavigationElement">
                            <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" href="{{ $child_item['url'] }}"
                                @if ($child_item['new_tab']) target="_blank" rel="noopener" @endif itemprop="url"
                                aria-label="{{ transValue($child_item['title']) }}">
                                @if ($child_item['new_tab'])
                                    <x-icon path="sl.linear.arrow-right-up" aria-hidden="true" class="footer__items-item-goto" />
                                @endif
                                @if (!empty($child_item['icon']))
                                    <x-icon path="{{ $child_item['icon'] }}"/>
                                @endif
                                <span itemprop="name">{{ transValue($child_item['title']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </div>
    @endforeach
@endif
