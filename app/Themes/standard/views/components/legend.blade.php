@props(['title', 'description' => null, 'icon' => null])

<div class="legend">
    <fieldset class="fieldset legend-block">
        <legend class="fieldset__legend legend-block__legend">
            <div class="legend-content">
                <div class="legend-text">
                    <h1>
                        @if($icon)
                            <span class="legend-icon">
                                <x-icon path="{{ $icon }}" />
                            </span>
                        @endif
                        {{ $title }}
                    </h1>

                    @if (! empty($description))
                        <p class="legend-description">
                            {!! __($description) !!}
                        </p>
                    @endif
                </div>
            </div>
            @if (isset($slot) && ! $slot->isEmpty())
                <div class="legend-actions">
                    {{ $slot }}
                </div>
            @endif
        </legend>
    </fieldset>
</div>