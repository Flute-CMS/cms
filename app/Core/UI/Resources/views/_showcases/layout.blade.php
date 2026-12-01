@switch($alias)

@case('accordion')
    @php($accItems = [
        ['heading' => 'What is this?', 'content' => 'A collapsible content panel.', 'open' => true],
        ['heading' => 'Is it accessible?', 'content' => 'Yes. Built on native disclosure semantics.'],
        ['heading' => 'Can I theme it?', 'content' => 'Every surface runs on design tokens.'],
    ])
    @if($mode === 'preview')
        <x-accordion :items="$accItems" style="width:100%;max-width:340px"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Single (first open)</span><div class="cmp-states__stage"><x-accordion :items="$accItems" style="width:100%;max-width:420px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Multiple (independent items)</span><div class="cmp-states__stage"><x-accordion multiple :items="[['heading' => 'Section one', 'content' => 'Open me and the others too.', 'open' => true], ['heading' => 'Section two', 'content' => 'Multiple lets several stay open.', 'open' => true]]" style="width:100%;max-width:420px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">All collapsed</span><div class="cmp-states__stage"><x-accordion :items="[['heading' => 'Closed item A', 'content' => 'Hidden until expanded.'], ['heading' => 'Closed item B', 'content' => 'Hidden until expanded.']]" style="width:100%;max-width:420px"/></div></div>
    @endif
    @break

@case('disclosure')
    @if($mode === 'preview')
        <x-disclosure label="Show more details" style="width:100%;max-width:340px">A single expandable region of content.</x-disclosure>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Collapsed (default)</span><div class="cmp-states__stage"><x-disclosure label="Billing information" style="width:100%;max-width:420px">Your card ending in 4242 will be charged monthly.</x-disclosure></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Expanded</span><div class="cmp-states__stage"><x-disclosure label="Shipping information" :open="true" style="width:100%;max-width:420px">Ships in 2-3 business days via standard delivery.</x-disclosure></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-disclosure label="Unavailable section" :disabled="true" style="width:100%;max-width:420px">Cannot be toggled.</x-disclosure></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Grouped</span><div class="cmp-states__stage"><x-disclosure-group style="width:100%;max-width:420px"><x-disclosure label="First">Content one.</x-disclosure><x-disclosure label="Second">Content two.</x-disclosure></x-disclosure-group></div></div>
    @endif
    @break

@case('card')
    @if($mode === 'preview')
        <x-card title="Card title" subtitle="Supporting subtitle" style="width:100%;max-width:300px">
            Cards group related content and actions.
            <x-slot:footer><x-button size="small">Action</x-button></x-slot:footer>
        </x-card>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Header / body / footer</span><div class="cmp-states__stage"><x-card title="Project overview" subtitle="Updated 2 hours ago" style="width:100%;max-width:320px">A complete card with a title, subtitle, body copy and a footer action row.<x-slot:footer><x-button size="small" type="secondary">Cancel</x-button><x-button size="small">Save</x-button></x-slot:footer></x-card></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Body only</span><div class="cmp-states__stage"><x-card style="width:100%;max-width:320px">Just body content — no header, no footer.</x-card></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variant: default</span><div class="cmp-states__stage"><x-card variant="default" title="Default" style="width:100%;max-width:220px">Default surface.</x-card></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variant: secondary</span><div class="cmp-states__stage"><x-card variant="secondary" title="Secondary" style="width:100%;max-width:220px">Secondary surface.</x-card></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variant: tertiary</span><div class="cmp-states__stage"><x-card variant="tertiary" title="Tertiary" style="width:100%;max-width:220px">Tertiary surface.</x-card></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variant: transparent</span><div class="cmp-states__stage"><x-card variant="transparent" title="Transparent" style="width:100%;max-width:220px">Transparent surface.</x-card></div></div>
    @endif
    @break

@case('surface')
    @if($mode === 'preview')
        <x-surface variant="secondary" style="padding:20px 28px;border-radius:12px">Surface</x-surface>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-surface variant="default" style="padding:18px 24px;border-radius:12px">Default surface</x-surface></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-surface variant="secondary" style="padding:18px 24px;border-radius:12px">Secondary surface</x-surface></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Tertiary</span><div class="cmp-states__stage"><x-surface variant="tertiary" style="padding:18px 24px;border-radius:12px">Tertiary surface</x-surface></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Transparent</span><div class="cmp-states__stage"><x-surface variant="transparent" style="padding:18px 24px;border-radius:12px">Transparent surface</x-surface></div></div>
    @endif
    @break

@case('separator')
    @if($mode === 'preview')
        <div style="width:220px"><span>Above</span><x-separator style="margin:12px 0"/><span>Below</span></div>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Horizontal</span><div class="cmp-states__stage"><div style="width:100%;max-width:360px"><x-separator/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Horizontal with label</span><div class="cmp-states__stage"><div style="width:100%;max-width:360px"><x-separator>OR</x-separator></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Vertical</span><div class="cmp-states__stage"><div style="display:flex;align-items:center;gap:16px;height:44px"><span>Left</span><x-separator orientation="vertical"/><span>Right</span></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variant: secondary</span><div class="cmp-states__stage"><div style="width:100%;max-width:360px"><x-separator variant="secondary"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variant: tertiary</span><div class="cmp-states__stage"><div style="width:100%;max-width:360px"><x-separator variant="tertiary"/></div></div></div>
    @endif
    @break

@case('toolbar')
    @if($mode === 'preview')
        <x-toolbar><x-button size="small" type="secondary">Bold</x-button><x-button size="small" type="secondary">Italic</x-button><x-button size="small" type="secondary">Link</x-button></x-toolbar>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Horizontal</span><div class="cmp-states__stage"><x-toolbar><x-button size="small" type="secondary">Bold</x-button><x-button size="small" type="secondary">Italic</x-button><x-separator orientation="vertical"/><x-button size="small" type="secondary">Link</x-button></x-toolbar></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Attached</span><div class="cmp-states__stage"><x-toolbar attached><x-button size="small" type="secondary">Left</x-button><x-button size="small" type="secondary">Center</x-button><x-button size="small" type="secondary">Right</x-button></x-toolbar></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Vertical</span><div class="cmp-states__stage"><x-toolbar vertical><x-button size="small" type="secondary">One</x-button><x-button size="small" type="secondary">Two</x-button><x-button size="small" type="secondary">Three</x-button></x-toolbar></div></div>
    @endif
    @break

@case('tabs')
    @if($mode === 'preview')
        <x-tabs name="cardtabs" :scrollable="false" style="width:100%;max-width:320px">
            <x-slot:headings>
                <x-tab-heading name="ct1" label="Account" :active="true"/>
                <x-tab-heading name="ct2" label="Password"/>
            </x-slot:headings>
            <x-tab-body><x-tab-content name="ct1" :active="true">Account settings.</x-tab-content><x-tab-content name="ct2">Password settings.</x-tab-content></x-tab-body>
        </x-tabs>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Segment (default)</span><div class="cmp-states__stage"><x-tabs name="seg" :scrollable="false" style="width:100%;max-width:420px"><x-slot:headings><x-tab-heading name="s1" label="Overview" :active="true"/><x-tab-heading name="s2" label="Activity"/><x-tab-heading name="s3" label="Settings"/></x-slot:headings><x-tab-body><x-tab-content name="s1" :active="true">Overview panel.</x-tab-content><x-tab-content name="s2">Activity panel.</x-tab-content><x-tab-content name="s3">Settings panel.</x-tab-content></x-tab-body></x-tabs></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Underline</span><div class="cmp-states__stage"><x-tabs name="und" variant="underline" :scrollable="false" style="width:100%;max-width:420px"><x-slot:headings><x-tab-heading name="u1" label="Photos" :active="true"/><x-tab-heading name="u2" label="Music"/><x-tab-heading name="u3" label="Videos" :disabled="true"/></x-slot:headings><x-tab-body><x-tab-content name="u1" :active="true">Photos panel.</x-tab-content><x-tab-content name="u2">Music panel.</x-tab-content><x-tab-content name="u3">Videos panel.</x-tab-content></x-tab-body></x-tabs></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Vertical</span><div class="cmp-states__stage"><x-tabs name="vert" orientation="vertical" :scrollable="false" style="width:100%;max-width:420px"><x-slot:headings><x-tab-heading name="v1" label="General" :active="true"/><x-tab-heading name="v2" label="Security"/></x-slot:headings><x-tab-body><x-tab-content name="v1" :active="true">General panel.</x-tab-content><x-tab-content name="v2">Security panel.</x-tab-content></x-tab-body></x-tabs></div></div>
    @endif
    @break

@case('modal')
    @if($mode === 'preview')
        <x-button type="secondary">Open modal</x-button>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage">
            <x-button size="small" type="secondary" data-modal-open="demo-modal-sm">Small</x-button>
            <x-button size="small" type="secondary" data-modal-open="demo-modal-md">Medium</x-button>
            <x-button size="small" type="secondary" data-modal-open="demo-modal-lg">Large</x-button>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Backdrop</span><div class="cmp-states__stage">
            <x-button size="small" type="secondary" data-modal-open="demo-modal-blur">Blur backdrop</x-button>
        </div></div>
        <x-modal id="demo-modal-sm" title="Small modal" size="sm" :inline="true">A compact confirmation dialog.<x-slot:footer><x-button size="small" data-modal-close="demo-modal-sm">OK</x-button></x-slot:footer></x-modal>
        <x-modal id="demo-modal-md" title="Medium modal" size="md" :inline="true">The default size, good for most forms and content.<x-slot:footer><x-button size="small" type="secondary" data-modal-close="demo-modal-md">Cancel</x-button><x-button size="small" data-modal-close="demo-modal-md">Confirm</x-button></x-slot:footer></x-modal>
        <x-modal id="demo-modal-lg" title="Large modal" size="lg" :inline="true">A roomier dialog for richer content and multi-column layouts.<x-slot:footer><x-button size="small" data-modal-close="demo-modal-lg">Done</x-button></x-slot:footer></x-modal>
        <x-modal id="demo-modal-blur" title="Blur backdrop" size="md" backdrop="blur" :inline="true">The page behind is blurred instead of dimmed.<x-slot:footer><x-button size="small" data-modal-close="demo-modal-blur">Close</x-button></x-slot:footer></x-modal>
    @endif
    @break

@case('alert-dialog')
    @if($mode === 'preview')
        <x-button type="danger">Delete account</x-button>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Destructive confirm</span><div class="cmp-states__stage">
            <x-button size="small" type="danger" data-modal-open="demo-alert-danger">Delete account</x-button>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Neutral confirm</span><div class="cmp-states__stage">
            <x-button size="small" type="secondary" data-modal-open="demo-alert-info">Discard changes</x-button>
        </div></div>
        <x-alert-dialog id="demo-alert-danger" title="Delete account?" size="sm">This action is permanent and cannot be undone.<x-slot:footer><x-button size="small" type="secondary" data-modal-close="demo-alert-danger">Cancel</x-button><x-button size="small" type="danger" data-modal-close="demo-alert-danger">Delete</x-button></x-slot:footer></x-alert-dialog>
        <x-alert-dialog id="demo-alert-info" title="Discard changes?" size="sm">Your unsaved edits will be lost.<x-slot:footer><x-button size="small" type="secondary" data-modal-close="demo-alert-info">Keep editing</x-button><x-button size="small" data-modal-close="demo-alert-info">Discard</x-button></x-slot:footer></x-alert-dialog>
    @endif
    @break

@case('drawer')
    @if($mode === 'preview')
        <x-button type="secondary">Open drawer</x-button>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Placement</span><div class="cmp-states__stage">
            <x-button size="small" type="secondary" data-modal-open="demo-drawer-left">Left</x-button>
            <x-button size="small" type="secondary" data-modal-open="demo-drawer-right">Right</x-button>
            <x-button size="small" type="secondary" data-modal-open="demo-drawer-top">Top</x-button>
            <x-button size="small" type="secondary" data-modal-open="demo-drawer-bottom">Bottom</x-button>
        </div></div>
        <x-drawer id="demo-drawer-left" placement="left" title="Left drawer">Slides in from the left edge.<x-slot:footer><x-button size="small" data-modal-close="demo-drawer-left">Close</x-button></x-slot:footer></x-drawer>
        <x-drawer id="demo-drawer-right" placement="right" title="Right drawer">Slides in from the right edge.<x-slot:footer><x-button size="small" data-modal-close="demo-drawer-right">Close</x-button></x-slot:footer></x-drawer>
        <x-drawer id="demo-drawer-top" placement="top" title="Top drawer">Drops down from the top; shows a drag handle.</x-drawer>
        <x-drawer id="demo-drawer-bottom" placement="bottom" title="Bottom sheet">Rises from the bottom as a sheet with a drag handle.</x-drawer>
    @endif
    @break

@default
    <span class="cmp-states__na">—</span>
@endswitch
