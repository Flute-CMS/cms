<x-card class="my-3 rounded">
    @if (!empty($title) || !empty($description))
        <div class="col">
            <legend>
                <h5>{{ __($title ?? '') }} @if ($popover)
                        <x-help-tip :content="$popover" />
                    @endif
                </h5>

                @if (!empty($description))
                    <small class="d-block text-muted mb-1 text-balance">
                        {!! __($description ?? '') !!}
                    </small>
                @endif

            @empty(!$commandBar)
                <div class="d-flex justify-content-end gap-2 px-4 py-3">
                    @foreach ($commandBar as $command)
                        <div>
                            {!! $command !!}
                        </div>
                    @endforeach
                </div>
            @endempty
        </legend>
    </div>
@endif

<x-admin::chart :config="$chart->toViz()" :height="$chart->height()" />
</x-card>
