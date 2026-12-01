@php
    $selectOptions = ['us' => 'United States', 'ca' => 'Canada', 'de' => 'Germany', 'jp' => 'Japan'];
    $listOptions = ['Apple', 'Banana', 'Cherry', 'Grape', 'Orange'];
@endphp
@switch($alias)

@case('button')
    @if($mode === 'preview')
        <x-button type="primary">Button</x-button>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Variants</span><div class="cmp-states__stage" style="gap:.5rem;flex-wrap:wrap"><x-button type="primary">Primary</x-button><x-button type="secondary">Secondary</x-button><x-button type="tertiary">Tertiary</x-button><x-button type="ghost">Ghost</x-button><x-button type="outline">Outline</x-button><x-button type="danger">Danger</x-button><x-button type="danger-soft">Danger soft</x-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage" style="gap:.5rem;align-items:center"><x-button type="primary" size="sm">Small</x-button><x-button type="primary" size="md">Medium</x-button><x-button type="primary" size="lg">Large</x-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage" style="gap:.5rem"><x-button type="primary" :disabled="true">Primary</x-button><x-button type="secondary" :disabled="true">Secondary</x-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Loading</span><div class="cmp-states__stage"><x-button type="primary" :loading="true">Loading</x-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Icon only</span><div class="cmp-states__stage" style="gap:.5rem"><x-button type="primary" :icon-only="true"><x-icon path="tb.outline.plus" /></x-button><x-button type="secondary" :icon-only="true"><x-icon path="sl.linear.settings" /></x-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Full width</span><div class="cmp-states__stage"><x-button type="primary" :block="true">Full width</x-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">As link</span><div class="cmp-states__stage"><x-button type="primary" href="#" :is-link="true">Link button</x-button></div></div>
    @endif
    @break

@case('button-group')
    @if($mode === 'preview')
        <x-button-group><x-button type="secondary">One</x-button><x-button type="secondary">Two</x-button><x-button type="secondary">Three</x-button></x-button-group>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Horizontal</span><div class="cmp-states__stage"><x-button-group><x-button type="secondary">Left</x-button><x-button type="secondary">Middle</x-button><x-button type="secondary">Right</x-button></x-button-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Vertical</span><div class="cmp-states__stage"><x-button-group orientation="vertical"><x-button type="secondary">Top</x-button><x-button type="secondary">Center</x-button><x-button type="secondary">Bottom</x-button></x-button-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Full width</span><div class="cmp-states__stage" style="width:100%"><x-button-group :full-width="true"><x-button type="secondary">A</x-button><x-button type="secondary">B</x-button></x-button-group></div></div>
    @endif
    @break

@case('toggle-button')
    @if($mode === 'preview')
        <x-toggle-button :selected="true">Bold</x-toggle-button>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default / Selected</span><div class="cmp-states__stage" style="gap:.5rem"><x-toggle-button>Off</x-toggle-button><x-toggle-button :selected="true">On</x-toggle-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage" style="gap:.5rem;align-items:center"><x-toggle-button size="sm">Small</x-toggle-button><x-toggle-button size="md">Medium</x-toggle-button><x-toggle-button size="lg">Large</x-toggle-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Ghost</span><div class="cmp-states__stage"><x-toggle-button variant="ghost" :selected="true">Ghost</x-toggle-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Icon only</span><div class="cmp-states__stage"><x-toggle-button :icon-only="true" :selected="true"><x-icon path="sl.linear.text-bold" /></x-toggle-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-toggle-button :disabled="true">Disabled</x-toggle-button></div></div>
    @endif
    @break

@case('toggle-button-group')
    @if($mode === 'preview')
        <x-toggle-button-group name="align"><x-toggle-button value="l" :selected="true">Left</x-toggle-button><x-toggle-button value="c">Center</x-toggle-button><x-toggle-button value="r">Right</x-toggle-button></x-toggle-button-group>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Single select</span><div class="cmp-states__stage"><x-toggle-button-group name="tg1"><x-toggle-button value="l" :selected="true">Left</x-toggle-button><x-toggle-button value="c">Center</x-toggle-button><x-toggle-button value="r">Right</x-toggle-button></x-toggle-button-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Multiple select</span><div class="cmp-states__stage"><x-toggle-button-group name="tg2" selection-mode="multiple"><x-toggle-button value="b" :selected="true"><x-icon path="sl.linear.text-bold" /></x-toggle-button><x-toggle-button value="i" :selected="true"><x-icon path="sl.linear.text-italic" /></x-toggle-button><x-toggle-button value="u"><x-icon path="sl.linear.text-underline" /></x-toggle-button></x-toggle-button-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Vertical</span><div class="cmp-states__stage"><x-toggle-button-group name="tg3" orientation="vertical"><x-toggle-button value="1" :selected="true">One</x-toggle-button><x-toggle-button value="2">Two</x-toggle-button></x-toggle-button-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Detached</span><div class="cmp-states__stage"><x-toggle-button-group name="tg4" :detached="true"><x-toggle-button value="a" :selected="true">A</x-toggle-button><x-toggle-button value="b">B</x-toggle-button></x-toggle-button-group></div></div>
    @endif
    @break

@case('close-button')
    @if($mode === 'preview')
        <x-close-button><x-icon path="tb.outline.x" /></x-close-button>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-close-button><x-icon path="tb.outline.x" /></x-close-button></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Custom label</span><div class="cmp-states__stage"><x-close-button aria-label="Dismiss"><x-icon path="tb.outline.x" /></x-close-button></div></div>
    @endif
    @break

@case('fields.input')
    @if($mode === 'preview')
        <x-fields.input name="email" value="hello@example.com" style="width:16rem" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Text</span><div class="cmp-states__stage"><x-fields.input name="fi1" placeholder="Type here" style="width:16rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-fields.input name="fi2" value="Filled value" style="width:16rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Prefix</span><div class="cmp-states__stage"><x-fields.input name="fi3" prefix="$" value="99.00" style="width:16rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Password (toggle)</span><div class="cmp-states__stage"><x-fields.input type="password" name="fi4" value="secret123" style="width:16rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-fields.input name="fi5" value="Read only" :read-only="true" style="width:16rem" /></div></div>
    @endif
    @break

@case('textfield')
    @if($mode === 'preview')
        <x-textfield name="tf" label="Name" placeholder="John Doe" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-textfield name="tf1" placeholder="Placeholder" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Label + description</span><div class="cmp-states__stage"><x-textfield name="tf2" label="Email" description="We never share it." placeholder="you@site.com" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Prefix / suffix</span><div class="cmp-states__stage"><x-textfield name="tf3" prefix="@" suffix=".com" value="username" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-textfield name="tf4" variant="secondary" value="Secondary" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Required</span><div class="cmp-states__stage"><x-textfield name="tf5" label="Required" :required="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-textfield name="tf6" :invalid="true" value="Wrong" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-textfield name="tf7" :disabled="true" value="Disabled" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Full width</span><div class="cmp-states__stage" style="width:100%"><x-textfield name="tf8" :full-width="true" placeholder="Full width" /></div></div>
    @endif
    @break

@case('search-field')
    @if($mode === 'preview')
        <x-search-field name="q" value="Search term" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-search-field name="sf1" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Label</span><div class="cmp-states__stage"><x-search-field name="sf2" label="Search" description="Type to filter" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-search-field name="sf3" value="flute" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-search-field name="sf4" :invalid="true" value="bad" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-search-field name="sf5" :disabled="true" value="off" /></div></div>
    @endif
    @break

@case('fields.textarea')
    @if($mode === 'preview')
        <x-fields.textarea name="bio" value="Multi-line text area." style="width:18rem" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-fields.textarea name="ta1" placeholder="Write something…" style="width:18rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-fields.textarea name="ta2" value="Some existing content here." style="width:18rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Rows = 2</span><div class="cmp-states__stage"><x-fields.textarea name="ta3" :rows="2" placeholder="Compact" style="width:18rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-fields.textarea name="ta4" variant="secondary" value="Secondary variant" style="width:18rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-fields.textarea name="ta5" :invalid="true" value="Invalid" style="width:18rem" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-fields.textarea name="ta6" :read-only="true" value="Read only" style="width:18rem" /></div></div>
    @endif
    @break

@case('number-field')
    @if($mode === 'preview')
        <x-number-field name="qty" value="3" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-number-field name="nf1" value="0" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Label + description</span><div class="cmp-states__stage"><x-number-field name="nf2" label="Quantity" description="How many?" value="5" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-number-field name="nf3" variant="secondary" value="2" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-number-field name="nf4" :invalid="true" value="99" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-number-field name="nf5" :disabled="true" value="7" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Full width</span><div class="cmp-states__stage" style="width:100%"><x-number-field name="nf6" :full-width="true" value="1" /></div></div>
    @endif
    @break

@case('input-group')
    @if($mode === 'preview')
        <x-input-group name="url" prefix="https://" value="example.com" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Prefix</span><div class="cmp-states__stage"><x-input-group name="ig1" prefix="$" value="10.00" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Suffix</span><div class="cmp-states__stage"><x-input-group name="ig2" suffix=".com" value="example" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Prefix + suffix</span><div class="cmp-states__stage"><x-input-group name="ig3" prefix="https://" suffix="/api" value="host" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-input-group name="ig4" variant="secondary" prefix="@" value="handle" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Textarea</span><div class="cmp-states__stage"><x-input-group name="ig5" type="textarea" prefix="Note" value="Multi-line group" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-input-group name="ig6" :invalid="true" prefix="$" value="bad" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-input-group name="ig7" :disabled="true" prefix="$" value="off" /></div></div>
    @endif
    @break

@case('fields.otp-input')
    @if($mode === 'preview')
        <x-fields.otp-input name="otp_p" :length="4" value="1234" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default (6)</span><div class="cmp-states__stage"><x-fields.otp-input name="otp1" :length="6" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Filled</span><div class="cmp-states__stage"><x-fields.otp-input name="otp2" :length="6" value="123456" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Grouped 3-3</span><div class="cmp-states__stage"><x-fields.otp-input name="otp3" groups="3,3" value="123456" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-fields.otp-input name="otp4" :length="4" variant="secondary" value="7890" /></div></div>
    @endif
    @break

@case('fields.select')
    @if($mode === 'preview')
        <x-fields.select name="country_p" :options="$selectOptions" value="us" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-fields.select name="sel1" :options="$selectOptions" value="us" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Label</span><div class="cmp-states__stage"><x-fields.select name="sel2" label="Country" :options="$selectOptions" value="de" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Placeholder</span><div class="cmp-states__stage"><x-fields.select name="sel3" :options="$selectOptions" :allow-empty="true" placeholder="Choose one" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-fields.select name="sel4" variant="secondary" :options="$selectOptions" value="ca" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-fields.select name="sel5" :invalid="true" :options="$selectOptions" value="jp" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-fields.select name="sel6" :disabled="true" :options="$selectOptions" value="us" /></div></div>
    @endif
    @break

@case('autocomplete')
    @if($mode === 'preview')
        <x-autocomplete name="fruit_p" :options="$listOptions" placeholder="Pick a fruit" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default (datalist)</span><div class="cmp-states__stage"><x-autocomplete name="ac1" :options="$listOptions" placeholder="Pick a fruit" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Overlay listbox</span><div class="cmp-states__stage"><x-autocomplete name="ac2" :overlay="true" :options="$listOptions" placeholder="Pick a fruit" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-autocomplete name="ac3" :options="$listOptions" value="Cherry" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-autocomplete name="ac4" :invalid="true" :options="$listOptions" placeholder="Pick a fruit" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-autocomplete name="ac5" :disabled="true" :options="$listOptions" placeholder="Pick a fruit" /></div></div>
    @endif
    @break

@case('combo-box')
    @if($mode === 'preview')
        <x-combo-box name="fruit_c" :options="$listOptions" placeholder="Select fruit" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-combo-box name="cb1" :options="$listOptions" placeholder="Select fruit" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Label</span><div class="cmp-states__stage"><x-combo-box name="cb2" label="Fruit" :options="$listOptions" placeholder="Select fruit" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-combo-box name="cb3" :options="$listOptions" value="Grape" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-combo-box name="cb4" :invalid="true" :options="$listOptions" placeholder="Select fruit" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-combo-box name="cb5" :disabled="true" :options="$listOptions" placeholder="Select fruit" /></div></div>
    @endif
    @break

@case('fields.checkbox')
    @if($mode === 'preview')
        <x-fields.checkbox name="cbx_p" label="Accept terms" :checked="true" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Unchecked</span><div class="cmp-states__stage"><x-fields.checkbox name="cx1" label="Subscribe" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Checked</span><div class="cmp-states__stage"><x-fields.checkbox name="cx2" label="Subscribe" :checked="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Description</span><div class="cmp-states__stage"><x-fields.checkbox name="cx3" label="Emails" description="Get product updates" :checked="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-fields.checkbox name="cx4" label="Secondary" variant="secondary" :checked="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-fields.checkbox name="cx5" label="Required" :invalid="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-fields.checkbox name="cx6" label="Disabled" :disabled="true" :checked="true" /></div></div>
    @endif
    @break

@case('checkbox-group')
    @if($mode === 'preview')
        <x-checkbox-group name="prefs_p" label="Preferences"><x-fields.checkbox name="prefs_p[]" value="a" label="Option A" :checked="true" /><x-fields.checkbox name="prefs_p[]" value="b" label="Option B" /></x-checkbox-group>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-checkbox-group name="cg1" label="Toppings"><x-fields.checkbox name="cg1[]" value="a" label="Cheese" :checked="true" /><x-fields.checkbox name="cg1[]" value="b" label="Bacon" /><x-fields.checkbox name="cg1[]" value="c" label="Onion" /></x-checkbox-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Description</span><div class="cmp-states__stage"><x-checkbox-group name="cg2" label="Notifications" description="Pick what you want"><x-fields.checkbox name="cg2[]" value="a" label="Email" :checked="true" /><x-fields.checkbox name="cg2[]" value="b" label="SMS" /></x-checkbox-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Error</span><div class="cmp-states__stage"><x-checkbox-group name="cg3" label="Agree" error="Selection required"><x-fields.checkbox name="cg3[]" value="a" label="I agree" :invalid="true" /></x-checkbox-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-checkbox-group name="cg4" label="Secondary" variant="secondary"><x-fields.checkbox name="cg4[]" value="a" label="One" variant="secondary" :checked="true" /><x-fields.checkbox name="cg4[]" value="b" label="Two" variant="secondary" /></x-checkbox-group></div></div>
    @endif
    @break

@case('radio-group')
    @if($mode === 'preview')
        <x-radio-group name="plan_p" legend="Plan"><x-radio value="free" label="Free" :checked="true" /><x-radio value="pro" label="Pro" /></x-radio-group>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-radio-group name="rg1" legend="Size"><x-radio value="s" label="Small" :checked="true" /><x-radio value="m" label="Medium" /><x-radio value="l" label="Large" /></x-radio-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-radio-group name="rg2" legend="Plan"><x-radio value="free" label="Free" small="For hobby projects" :checked="true" /><x-radio value="pro" label="Pro" small="For teams" /></x-radio-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Inline</span><div class="cmp-states__stage"><x-radio-group name="rg3" variant="inline" legend="Answer"><x-radio value="y" label="Yes" :checked="true" /><x-radio value="n" label="No" /></x-radio-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled item</span><div class="cmp-states__stage"><x-radio-group name="rg4" legend="Tier"><x-radio value="a" label="Available" :checked="true" /><x-radio value="b" label="Locked" :disabled="true" /></x-radio-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Error</span><div class="cmp-states__stage"><x-radio-group name="rg5" legend="Required"><x-radio value="a" label="Pick me" error="Please choose" /></x-radio-group></div></div>
    @endif
    @break

@case('fields.toggle')
    @if($mode === 'preview')
        <x-fields.toggle name="sw_p" label="Enabled" :checked="true" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Off / On</span><div class="cmp-states__stage" style="gap:1rem"><x-fields.toggle name="sw1" label="Off" /><x-fields.toggle name="sw2" label="On" :checked="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Description</span><div class="cmp-states__stage"><x-fields.toggle name="sw3" label="Wi-Fi" description="Connect automatically" :checked="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage" style="gap:1rem;align-items:center"><x-fields.toggle name="sw4" size="sm" label="Small" :checked="true" /><x-fields.toggle name="sw5" size="md" label="Medium" :checked="true" /><x-fields.toggle name="sw6" size="lg" label="Large" :checked="true" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-fields.toggle name="sw7" label="Invalid" error="Must be enabled" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-fields.toggle name="sw8" label="Disabled" :disabled="true" :checked="true" /></div></div>
    @endif
    @break

@case('slider')
    @if($mode === 'preview')
        <x-slider name="vol_p" :value="40" style="width:14rem" />
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage" style="width:14rem"><x-slider name="sl1" :value="30" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Label</span><div class="cmp-states__stage" style="width:14rem"><x-slider name="sl2" label="Volume" :value="60" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Custom range/step</span><div class="cmp-states__stage" style="width:14rem"><x-slider name="sl3" :min="0" :max="10" :step="2" :value="6" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage" style="width:14rem"><x-slider name="sl4" :read-only="true" :value="50" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage" style="width:14rem"><x-slider name="sl5" :invalid="true" :value="80" /></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage" style="width:14rem"><x-slider name="sl6" :disabled="true" :value="20" /></div></div>
    @endif
    @break

@case('forms.field')
    @if($mode === 'preview')
        <x-forms.field label="Profile"><x-textfield name="ff_p" placeholder="Display name" /></x-forms.field>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">With legend</span><div class="cmp-states__stage"><x-forms.field label="Account"><x-textfield name="ff1" label="Username" placeholder="john" /></x-forms.field></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Grouped controls</span><div class="cmp-states__stage"><x-forms.field label="Notifications"><x-fields.checkbox name="ff2a" label="Email" :checked="true" /><x-fields.checkbox name="ff2b" label="SMS" /></x-forms.field></div></div>
    @endif
    @break

@case('fieldset')
    @if($mode === 'preview')
        <x-fieldset legend="Details"><x-textfield name="fs_p" label="Name" placeholder="Jane" /></x-fieldset>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">With legend</span><div class="cmp-states__stage"><x-fieldset legend="Shipping"><x-textfield name="fs1" label="Address" placeholder="Street" /></x-fieldset></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Multiple fields</span><div class="cmp-states__stage"><x-fieldset legend="Preferences"><x-fields.toggle name="fs2a" label="Dark mode" :checked="true" /><x-fields.toggle name="fs2b" label="Compact" /></x-fieldset></div></div>
    @endif
    @break

@case('forms.label')
    @if($mode === 'preview')
        <x-forms.label for="lbl_p">Field label</x-forms.label>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-forms.label for="l1">Email address</x-forms.label></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Required</span><div class="cmp-states__stage"><x-forms.label for="l2" :required="true">Full name</x-forms.label></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-forms.label for="l3" :invalid="true">Password</x-forms.label></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-forms.label for="l4" :disabled="true">Disabled field</x-forms.label></div></div>
    @endif
    @break

@case('description')
    @if($mode === 'preview')
        <x-description>Helper text below a field.</x-description>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-description>We'll never share your email.</x-description></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Paired with field</span><div class="cmp-states__stage" style="flex-direction:column;align-items:flex-start;gap:.25rem"><x-forms.label for="d2">Email</x-forms.label><x-fields.input name="d2i" placeholder="you@site.com" style="width:16rem" /><x-description>Used for account recovery.</x-description></div></div>
    @endif
    @break

@case('field-error')
    @if($mode === 'preview')
        <x-field-error>This field is required.</x-field-error>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-field-error>This field is required.</x-field-error></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Paired with field</span><div class="cmp-states__stage" style="flex-direction:column;align-items:flex-start;gap:.25rem"><x-forms.label for="fe2" :invalid="true">Password</x-forms.label><x-fields.input type="password" name="fe2i" value="123" style="width:16rem" /><x-field-error field="fe2i">Must be at least 8 characters.</x-field-error></div></div>
    @endif
    @break

@default
    <span class="cmp-states__na">—</span>
@endswitch
