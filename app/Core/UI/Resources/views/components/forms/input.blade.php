@props(['type' => 'text', 'name' => '', 'value' => '', 'prefix' => '', 'readOnly' => false, 'postPrefix' => false, 'toggle' => true, 'filePond' => false, 'filePondOptions' => [], 'defaultFile' => null, 'description' => null, 'help' => null, 'variant' => 'primary', 'fullWidth' => false, 'error' => null])
@php
    $uploadDefaultFiles = null;
    if ($type === 'file' && $filePond && !empty($filePondOptions['files']) && is_array($filePondOptions['files'])) {
        $urls = array_values(array_filter(array_map(fn ($file) => is_array($file) ? ($file['source'] ?? null) : (is_string($file) ? $file : null), $filePondOptions['files'])));
        $uploadDefaultFiles = $urls ? json_encode($urls, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
    }
    $uploadLabels = null;
    if ($type === 'file' && $filePond) {
        $labelKeys = ['def.drag_and_drop', 'def.browse', 'def.up_to', 'def.files_max', 'def.upload_file', 'def.remove'];
        $uploadLabels = json_encode(array_combine($labelKeys, array_map(fn ($key) => __($key), $labelKeys)), JSON_UNESCAPED_UNICODE);
    }
@endphp
@if ($type === 'file' && $filePond)
    <input type="hidden" name="{{ str_replace('[]', '', $name) }}_clear" value="0" data-filepond-clear="{{ $name }}" />
    <input type="file" name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" data-upload data-labels="{{ $uploadLabels }}" data-default-file="{{ $defaultFile }}" @if($uploadDefaultFiles) data-default-files='{{ $uploadDefaultFiles }}' @endif data-accept="{{ $attributes->get('accept', '') }}" @if($attributes->get('max-size')) data-max-size="{{ $attributes->get('max-size') }}" @endif @if($attributes->get('min-size')) data-min-size="{{ $attributes->get('min-size') }}" @endif @if($attributes->get('max-files')) data-max-files="{{ $attributes->get('max-files') }}" @endif {{ $attributes->except(['max-size', 'min-size', 'max-files'])->merge(['class' => 'input__field']) }} />
@elseif($type === 'range')
    @php $controlAttributes = $attributes->except(['class', 'min', 'max', 'step', 'disabled', 'required', 'id', 'aria-label']); @endphp
    @include('ui::components.slider', ['name' => $name, 'value' => $value, 'min' => $attributes->get('min', 0), 'max' => $attributes->get('max', 100), 'step' => $attributes->get('step', 1), 'disabled' => $attributes->has('disabled'), 'readOnly' => $readOnly, 'required' => $attributes->has('required'), 'inputId' => $attributes->get('id'), 'label' => $attributes->get('aria-label'), 'nativeAttributes' => $controlAttributes, 'class' => $attributes->get('class')])
@elseif($type === 'color')
    @php $controlAttributes = $attributes->except(['class', 'disabled', 'required']); @endphp
    @include('ui::components.color-field', ['name' => $name, 'value' => $value, 'disabled' => $attributes->has('disabled'), 'readOnly' => $readOnly, 'required' => $attributes->has('required'), 'nativeAttributes' => $controlAttributes, 'class' => $attributes->get('class')])
@elseif ($type === 'date' || $type === 'time' || $type === 'datetime-local')
    @php
        $dateProps = [
            'name' => $name,
            'value' => $value,
            'id' => $attributes->get('id', $name),
            'disabled' => filter_var($readOnly, FILTER_VALIDATE_BOOLEAN) || $attributes->has('disabled'),
            'required' => $attributes->has('required'),
            'min' => $attributes->get('min'),
            'max' => $attributes->get('max'),
            'invalid' => $error !== null && $error !== '',
        ];
        $description = $description ?? $help;
    @endphp
    @if ($type === 'date')
        <x-date-picker :name="$dateProps['name']" :value="$dateProps['value']" :id="$dateProps['id']" :disabled="$dateProps['disabled']" :required="$dateProps['required']" :min="$dateProps['min']" :max="$dateProps['max']" :invalid="$dateProps['invalid']" :description="$description" />
    @else
        <div class="date-field" data-field-root data-ui>
            <x-date-input-group :type="$type" :name="$dateProps['name']" :value="$dateProps['value']" :id="$dateProps['id']" :disabled="$dateProps['disabled']" :required="$dateProps['required']" :min="$dateProps['min']" :max="$dateProps['max']" :invalid="$dateProps['invalid']" />
            @if($description !== null)<span class="description" data-slot="description">{{ $description }}</span>@endif
        </div>
    @endif
    <x-field-error :field="$name">{{ $error }}</x-field-error>
@else
    @php
        $kind = $type === 'search' ? 'search-field' : ($type === 'number' ? 'number-field' : 'text-field');
        $isTextfield = $kind === 'text-field';
        $disabled = filter_var($readOnly, FILTER_VALIDATE_BOOLEAN) || $attributes->has('disabled');
        $fieldKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
        $errorId = 'field-error-' . $fieldKey;
        $description = $description ?? $help;
        $descriptionId = 'field-description-' . $fieldKey;
        $groupClass = $isTextfield ? 'input-group' : $kind . '__group';
        $inputSlot = $type === 'number' ? 'number-field-input' : ($type === 'search' ? 'search-field-input' : 'input-group-input');
        $inputClass = $isTextfield ? 'input-group__input' : $kind . '__input';
        // Additive kit modifiers: defaults (variant=primary, fullWidth=false) emit nothing → markup unchanged.
        $isFullWidth = filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN);
        $rootFullWidth = $isFullWidth ? ($isTextfield ? ' textfield--full-width' : ' ' . $kind . '--full-width') : '';
        $groupFullWidth = $isFullWidth ? ' ' . $groupClass . '--full-width' : '';
        $groupVariant = ($variant === 'secondary' && $groupClass === 'input-group') ? ' ' . $groupClass . '--secondary' : '';
    @endphp
    <div class="{{ $kind }}{{ $isTextfield ? ' textfield' : '' }}{{ $rootFullWidth }}" data-field-root data-ui @if($disabled) data-disabled="true" @endif>
        <div class="{{ $groupClass }}{{ $groupFullWidth }}{{ $groupVariant }}" data-field-group @if($disabled) data-disabled="true" @endif>
            @if ($type === 'number')<button type="button" class="number-field__decrement-button" slot="decrement" aria-label="{{ __('def.step_down') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled) data-stepper="down"><span data-slot="number-field-decrement-button-icon"><x-icon path="tb.outline.minus" /></span></button>@endif
            @if ($prefix)<span @if($isTextfield) class="input-group__prefix" data-slot="input-group-prefix" @endif>{{ $prefix }}</span>@endif
            <input type="{{ $type }}" name="{{ $name }}" data-field="{{ $attributes->get('data-field', $name) }}" data-slot="{{ $inputSlot }}" id="{{ $attributes->get('id', $name) }}" value="{{ $value }}" @if($description !== null) aria-describedby="{{ $descriptionId }}" @endif @if($disabled) data-disabled="true" @endif @disabled($disabled) {{ $attributes->except(['id', 'data-field'])->merge(['class' => $inputClass]) }} />
            @if($type === 'password' && $toggle)<button type="button" data-password-toggle class="input__toggle-btn input-group__suffix" data-slot="input-group-suffix" aria-label="{{ __('def.show_password') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled)><x-icon class="icon-eye" path="sl.linear.eye" /><x-icon class="icon-eye-slash" path="sl.linear.eye-closed" style="display: none;" /></button>@endif
            @if ($postPrefix)<span @if($isTextfield) class="input-group__suffix" data-slot="input-group-suffix" @endif>{{ $postPrefix }}</span>@endif
            @if ($type === 'search')<button type="button" class="close-button search-field__clear-button" slot="clear" data-slot="search-field-clear-button" aria-label="{{ __('def.clear') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled)><span data-slot="close-button-icon"><x-icon path="tb.outline.x" /></span></button>@endif
            @if ($type === 'number')<button type="button" class="number-field__increment-button" slot="increment" aria-label="{{ __('def.step_up') }}" @if($disabled) data-disabled="true" @endif @disabled($disabled) data-stepper="up"><span data-slot="number-field-increment-button-icon"><x-icon path="tb.outline.plus" /></span></button>@endif
        </div>
        @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
        <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
    </div>
@endif
