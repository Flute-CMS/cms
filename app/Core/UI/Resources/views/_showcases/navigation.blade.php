@switch($alias)

@case('breadcrumbs')
    @if($mode === 'preview')
        <x-breadcrumbs :items="[['title' => 'Home', 'url' => '#'], ['title' => 'Components', 'url' => '#'], ['title' => 'Breadcrumbs']]"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-breadcrumbs :items="[['title' => 'Home', 'url' => '#'], ['title' => 'Components', 'url' => '#'], ['title' => 'Breadcrumbs']]"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Two levels</span><div class="cmp-states__stage"><x-breadcrumbs :items="[['title' => 'Home', 'url' => '#'], ['title' => 'Current']]"/></div></div>
    @endif
    @break

@case('link')
    @if($mode === 'preview')
        <x-link href="#">Link</x-link>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-link href="#">Internal link</x-link></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">External</span><div class="cmp-states__stage"><x-link href="https://example.com" external>External link</x-link></div></div>
    @endif
    @break

@case('pagination')
    @if($mode === 'preview')
        <x-pagination :page="2" :total-pages="5" href="#page-:page" previous-label="Prev" next-label="Next"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Middle page</span><div class="cmp-states__stage"><x-pagination :page="3" :total-pages="6" href="#page-:page" previous-label="Prev" next-label="Next"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">First page</span><div class="cmp-states__stage"><x-pagination :page="1" :total-pages="4" href="#page-:page" previous-label="Prev" next-label="Next"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Compact</span><div class="cmp-states__stage"><x-pagination :page="2" :total-pages="3" href="#page-:page" size="sm" previous-label="Prev" next-label="Next"/></div></div>
    @endif
    @break

@default
    <span class="cmp-states__na">—</span>
@endswitch
