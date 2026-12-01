@if (empty($html))
    @t('widgets.editor_empty')
@else
    @if ($inCard)
        <x-card class="content-editor md-content" bodyClass="card-body" withoutPadding>
            <div hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                {!! $html !!}
            </div>
        </x-card>
    @else
        <div class="content-editor widget-editor md-content" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
            {!! $html !!}
        </div>
    @endif
@endif
