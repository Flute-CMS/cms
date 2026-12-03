<div class="fs-panel" data-fs-drop>
    @foreach ($children ?? [] as $child)
        {!! $child['html'] !!}
    @endforeach
</div>
