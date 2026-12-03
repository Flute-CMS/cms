@switch($alias)

@case('color-area')
    @if($mode === 'preview')
        <div style="width:150px"><x-color-area value="#3b82f6"/></div>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#3b82f6"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Red hue</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#ef4444"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Green hue</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#22c55e"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Show dots</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#a855f7" :show-dots="true"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#3b82f6" :disabled="true"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#3b82f6" :read-only="true"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><div style="width:160px"><x-color-area value="#3b82f6" :invalid="true"/></div></div></div>
    @endif
    @break

@case('color-field')
    @if($mode === 'preview')
        <x-color-field value="#3b82f6"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-color-field value="#3b82f6"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With label</span><div class="cmp-states__stage"><x-color-field value="#22c55e" label="Brand color"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-color-field value="#a855f7" label="Accent" description="Pick a hex color"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-color-field value="#3b82f6" label="Color" :disabled="true"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-color-field value="#3b82f6" label="Color" :read-only="true"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-color-field value="#ef4444" label="Color" :invalid="true" error="Invalid color"/></div></div>
    @endif
    @break

@case('color-picker')
    @if($mode === 'preview')
        <x-color-picker value="#3b82f6" label="Color"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-color-picker value="#3b82f6" label="Color"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Green value</span><div class="cmp-states__stage"><x-color-picker value="#22c55e" label="Brand"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-color-picker value="#3b82f6" label="Color" :disabled="true"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-color-picker value="#a855f7" label="Color" :read-only="true"/></div></div>
    @endif
    @break

@case('color-slider')
    @if($mode === 'preview')
        <x-color-slider :value="210" style="width:200px"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Hue 0</span><div class="cmp-states__stage"><x-color-slider :value="0" style="width:200px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Hue 210</span><div class="cmp-states__stage"><x-color-slider :value="210" style="width:200px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With label</span><div class="cmp-states__stage"><x-color-slider :value="120" label="Hue" style="width:200px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Vertical</span><div class="cmp-states__stage"><x-color-slider :value="300" orientation="vertical" style="height:140px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-color-slider :value="210" :disabled="true" style="width:200px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-color-slider :value="60" :read-only="true" style="width:200px"/></div></div>
    @endif
    @break

@case('color-swatch')
    @if($mode === 'preview')
        <x-color-swatch value="#3b82f6" size="lg"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Size xs</span><div class="cmp-states__stage"><x-color-swatch value="#3b82f6" size="xs"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Size sm</span><div class="cmp-states__stage"><x-color-swatch value="#3b82f6" size="sm"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Size md</span><div class="cmp-states__stage"><x-color-swatch value="#3b82f6" size="md"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Size lg</span><div class="cmp-states__stage"><x-color-swatch value="#3b82f6" size="lg"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Circle</span><div class="cmp-states__stage"><x-color-swatch value="#22c55e" size="lg" shape="circle"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Square</span><div class="cmp-states__stage"><x-color-swatch value="#a855f7" size="lg" shape="square"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Colors</span><div class="cmp-states__stage" style="display:flex;gap:.5rem"><x-color-swatch value="#ef4444" size="md"/><x-color-swatch value="#f59e0b" size="md"/><x-color-swatch value="#22c55e" size="md"/><x-color-swatch value="#3b82f6" size="md"/><x-color-swatch value="#a855f7" size="md"/></div></div>
    @endif
    @break

@case('color-swatch-picker')
    @php $palette = ['#ef4444', '#f59e0b', '#22c55e', '#3b82f6', '#a855f7', '#ec4899']; @endphp
    @if($mode === 'preview')
        <x-color-swatch-picker :colors="$palette" value="#3b82f6"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-color-swatch-picker :colors="$palette" value="#3b82f6"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Square</span><div class="cmp-states__stage"><x-color-swatch-picker :colors="$palette" value="#22c55e" shape="square"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Size sm</span><div class="cmp-states__stage"><x-color-swatch-picker :colors="$palette" value="#a855f7" size="sm"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Size lg</span><div class="cmp-states__stage"><x-color-swatch-picker :colors="$palette" value="#ef4444" size="lg"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-color-swatch-picker :colors="$palette" value="#3b82f6" :disabled="true"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-color-swatch-picker :colors="$palette" value="#f59e0b" :read-only="true"/></div></div>
    @endif
    @break

@default
    <span class="cmp-states__na">—</span>
@endswitch
