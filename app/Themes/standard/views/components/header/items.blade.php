@foreach ($items as $_item)
    <li class="navbar__item" data-header-item>@include($_item->view, $_item->data)</li>
@endforeach
