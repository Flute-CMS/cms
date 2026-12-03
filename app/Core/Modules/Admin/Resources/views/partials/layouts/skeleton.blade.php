@foreach ($skeletons as $skel)
    @include('admin::partials.layouts.skeleton-item', ['skel' => $skel])
@endforeach
