<div class="fs-tab" data-fs-drop>
    @foreach ($children ?? [] as $child)
        {!! $child['html'] !!}
    @endforeach
</div>
