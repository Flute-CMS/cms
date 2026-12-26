@php
    $blocks = page()->getBlocks();
    $stackContent = trim($__env->yieldPushContent('content') . ($sections['content'] ?? ''));

    $hasBlocks = !empty($blocks);

    if(sizeof($blocks) === 1) {
        if($blocks[0]->widget === 'Content') {
            $hasBlocks = false;
        } 
    }

    // Visitors get a calm empty page; whoever can add blocks is told where.
    $canEdit = !$hasBlocks && empty($stackContent) && user()->can(\Flute\Core\Modules\Studio\Inserts\InsertStore::PERMISSION);

    if (!$hasBlocks && empty($stackContent)) {
        \Flute\Core\Modules\Studio\Http\StudioMissingPage::markEmpty();
    }
    $inStudio = $canEdit && \Flute\Core\Modules\Studio\Http\StudioInjector::requested() !== '';
@endphp

@if (!$hasBlocks && empty($stackContent))
    <div class="container mt-5" data-fs-empty>
        <div class="row justify-content-center align-items-center">
            <div class="col-md-6 col-lg-4">
                <x-card class="page-no-widgets">
                    <div class="icon">
                        <x-icon :path="$canEdit ? 'sl.linear.widget-add' : 'sl.linear.hourglass'" />
                    </div>
                    <x-typography variant="h4" class="page-no-widgets__title">
                        {{ __($canEdit ? 'widgets.no_widgets_editor' : 'widgets.no_widgets') }}
                    </x-typography>
                    <x-typography variant="body" color="muted" class="description">
                        {{ __($inStudio ? 'widgets.no_widgets_in_studio' : ($canEdit ? 'widgets.no_widgets_editor_text' : 'widgets.no_widgets_description')) }}
                    </x-typography>
                    @if ($canEdit && !$inStudio)
                        <x-button type="accent" href="{{ url(request()->getPathInfo() ?: '/') }}?studio=1" hx-boost="false">
                            {{ __('widgets.no_widgets_open_studio') }}
                        </x-button>
                    @endif
                </x-card>
            </div>
        </div>
    </div>
@endif
