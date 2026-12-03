@switch($alias)

@case('alert')
    @if($mode === 'preview')
        <x-alert type="success" title="Payment received" :with-close="false">Your order has been confirmed.</x-alert>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Info</span><div class="cmp-states__stage"><x-alert type="info" title="Heads up">A new version is available.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Success</span><div class="cmp-states__stage"><x-alert type="success" title="Saved">Changes were saved successfully.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Warning</span><div class="cmp-states__stage"><x-alert type="warning" title="Storage almost full">You have used 90% of your quota.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Danger</span><div class="cmp-states__stage"><x-alert type="danger" title="Something went wrong">We could not process your request.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-alert type="default" title="Note">A neutral informational message.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Outline</span><div class="cmp-states__stage"><x-alert type="accent" title="Accent" only-borders>Transparent surface with a status border.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Without title</span><div class="cmp-states__stage"><x-alert type="success">Description only, no title.</x-alert></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Not dismissible</span><div class="cmp-states__stage"><x-alert type="info" title="Persistent" :with-close="false">This alert has no close button.</x-alert></div></div>
    @endif
    @break

@case('avatar')
    @if($mode === 'preview')
        <x-avatar fallback="FL" variant="accent"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage"><x-avatar size="sm" fallback="SM"/><x-avatar fallback="MD"/><x-avatar size="lg" fallback="LG"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Image</span><div class="cmp-states__stage"><x-avatar src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='80' height='80'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='1' y2='1'%3E%3Cstop offset='0' stop-color='%23f0997d'/%3E%3Cstop offset='1' stop-color='%23c15f3c'/%3E%3C/linearGradient%3E%3C/defs%3E%3Crect width='80' height='80' fill='url(%23g)'/%3E%3Ccircle cx='40' cy='32' r='14' fill='%23fff' fill-opacity='.9'/%3E%3Ccircle cx='40' cy='80' r='24' fill='%23fff' fill-opacity='.9'/%3E%3C/svg%3E" alt="User"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Fallback variants</span><div class="cmp-states__stage"><x-avatar fallback="DF"/><x-avatar variant="accent" fallback="AC"/><x-avatar variant="success" fallback="OK"/><x-avatar variant="warning" fallback="WN"/><x-avatar variant="danger" fallback="DG"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Soft</span><div class="cmp-states__stage"><x-avatar soft variant="accent" fallback="SF"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Group</span><div class="cmp-states__stage"><span style="display:inline-flex"><x-avatar variant="accent" fallback="A" style="margin-right:-8px;box-shadow:0 0 0 2px var(--surface-secondary)"/><x-avatar variant="success" fallback="B" style="margin-right:-8px;box-shadow:0 0 0 2px var(--surface-secondary)"/><x-avatar variant="warning" fallback="C" style="box-shadow:0 0 0 2px var(--surface-secondary)"/></span></div></div>
    @endif
    @break

@case('badge')
    @if($mode === 'preview')
        <x-badge-anchor><x-avatar fallback="FL" variant="accent"/><x-badge type="danger" placement="top-right">5</x-badge></x-badge-anchor>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Colors</span><div class="cmp-states__stage"><x-badge>1</x-badge><x-badge type="accent">2</x-badge><x-badge type="success">3</x-badge><x-badge type="warning">4</x-badge><x-badge type="danger">5</x-badge></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variants</span><div class="cmp-states__stage"><x-badge type="accent" variant="primary">Solid</x-badge><x-badge type="accent" variant="secondary">Flat</x-badge><x-badge type="accent" soft>Soft</x-badge></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage"><x-badge type="accent" size="sm">SM</x-badge><x-badge type="accent">MD</x-badge><x-badge type="accent" size="lg">LG</x-badge></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Dot</span><div class="cmp-states__stage"><x-badge type="success"></x-badge><x-badge type="danger"></x-badge><x-badge type="warning"></x-badge></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Overflow (max 9)</span><div class="cmp-states__stage"><x-badge type="danger" :max="9">42</x-badge></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Anchored on avatar</span><div class="cmp-states__stage"><x-badge-anchor><x-avatar fallback="AV"/><x-badge type="success" placement="top-right"></x-badge></x-badge-anchor><x-badge-anchor><x-avatar fallback="AV"/><x-badge type="danger" placement="bottom-right">9</x-badge></x-badge-anchor></div></div>
    @endif
    @break

@case('chip')
    @if($mode === 'preview')
        <x-chip type="accent" variant="soft">New</x-chip>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Colors</span><div class="cmp-states__stage"><x-chip>Default</x-chip><x-chip type="accent">Accent</x-chip><x-chip type="success">Success</x-chip><x-chip type="warning">Warning</x-chip><x-chip type="danger">Danger</x-chip></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Variants</span><div class="cmp-states__stage"><x-chip type="accent" variant="primary">Solid</x-chip><x-chip type="accent" variant="secondary">Flat</x-chip><x-chip type="accent" variant="soft">Soft</x-chip><x-chip type="accent" variant="tertiary">Ghost</x-chip></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage"><x-chip type="accent" size="sm">Small</x-chip><x-chip type="accent" size="md">Medium</x-chip><x-chip type="accent" size="lg">Large</x-chip></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With icon</span><div class="cmp-states__stage"><x-chip type="success" variant="soft" icon="sl.linear.unread">Verified</x-chip></div></div>
    @endif
    @break

@case('dropdown')
    @if($mode === 'preview')
        {{-- static trigger snapshot: a real <button> would nest inside the card's own button --}}
        <span class="button button--secondary">Menu <x-icon path="sl.linear.alt-arrow-down"/></span>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Trigger + menu (click to open)</span><div class="cmp-states__stage">
            <x-dropdown id="showcase-dropdown" label="Actions">
                <x-menu.item value="edit">Edit</x-menu.item>
                <x-menu.item value="duplicate">Duplicate</x-menu.item>
                <x-menu.item value="share" submenu>Share</x-menu.item>
                <x-menu.item value="delete" variant="danger">Delete</x-menu.item>
            </x-dropdown>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Anatomy (inline menu)</span><div class="cmp-states__stage"><div class="dropdown__menu" style="min-width:200px">
            <x-menu.item value="profile">Profile</x-menu.item>
            <x-menu.item value="settings" description="Preferences and account">Settings</x-menu.item>
            <x-menu.item value="logout" variant="danger">Log out</x-menu.item>
        </div></div></div>
    @endif
    @break

@case('kbd')
    @if($mode === 'preview')
        <span style="display:inline-flex;gap:4px"><x-kbd>⌘</x-kbd><x-kbd>K</x-kbd></span>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Single key</span><div class="cmp-states__stage"><x-kbd>⌘</x-kbd><x-kbd>⇧</x-kbd><x-kbd>Esc</x-kbd></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Combination</span><div class="cmp-states__stage"><span style="display:inline-flex;gap:4px"><x-kbd>⌘</x-kbd><x-kbd>⇧</x-kbd><x-kbd>P</x-kbd></span></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Light variant</span><div class="cmp-states__stage"><x-kbd variant="light">Ctrl</x-kbd></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With abbreviation</span><div class="cmp-states__stage"><x-kbd abbr="Command">⌘</x-kbd></div></div>
    @endif
    @break

@case('listbox')
    @if($mode === 'preview')
        <x-listbox label="Cities" style="min-width:180px">
            <x-listbox.item value="a">Amsterdam</x-listbox.item>
            <x-listbox.item value="b" selected>Berlin</x-listbox.item>
            <x-listbox.item value="c">Chicago</x-listbox.item>
        </x-listbox>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Selection + states</span><div class="cmp-states__stage"><x-listbox label="Options" style="min-width:220px">
            <x-listbox.item value="new">New file</x-listbox.item>
            <x-listbox.item value="open" selected>Open recent</x-listbox.item>
            <x-listbox.item value="save" disabled>Save (disabled)</x-listbox.item>
            <x-listbox.item value="delete" variant="danger">Delete</x-listbox.item>
        </x-listbox></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-listbox label="Plans" style="min-width:240px">
            <x-listbox.item value="free" description="For personal projects">Free</x-listbox.item>
            <x-listbox.item value="pro" description="For growing teams" selected>Pro</x-listbox.item>
        </x-listbox></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sections</span><div class="cmp-states__stage"><x-listbox label="Grouped" style="min-width:220px">
            <x-listbox.section label="Recent"><x-listbox.item value="doc1">Report.pdf</x-listbox.item><x-listbox.item value="doc2">Budget.xlsx</x-listbox.item></x-listbox.section>
            <x-listbox.section label="Shared"><x-listbox.item value="doc3" selected>Roadmap.md</x-listbox.item></x-listbox.section>
        </x-listbox></div></div>
    @endif
    @break

@case('popover')
    @if($mode === 'preview')
        {{-- static trigger snapshot (avoid nesting a <button> inside the card button) --}}
        <span class="button button--secondary">Details</span>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Trigger (click to open)</span><div class="cmp-states__stage">
            <x-popover id="showcase-popover" trigger="Details" heading="Quick info">
                <p style="margin:0;max-width:220px">Popovers float a small panel above the trigger with an arrow pointer.</p>
            </x-popover>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Anatomy (inline)</span><div class="cmp-states__stage"><div class="popover" style="position:static;display:block"><div class="popover__dialog"><div class="popover__heading">Heading</div><p style="margin:6px 0 0;max-width:220px">Body content of the popover panel.</p></div></div></div></div>
    @endif
    @break

@case('skeleton')
    @if($mode === 'preview')
        <div style="display:flex;flex-direction:column;gap:10px;width:200px"><x-skeleton height="14px" radius="6px"/><x-skeleton height="14px" width="70%" radius="6px"/></div>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Text lines</span><div class="cmp-states__stage"><div style="display:flex;flex-direction:column;gap:10px;width:260px"><x-skeleton height="14px" radius="6px"/><x-skeleton height="14px" radius="6px"/><x-skeleton height="14px" width="60%" radius="6px"/></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Avatar + text</span><div class="cmp-states__stage"><div style="display:flex;gap:12px;align-items:center"><x-skeleton width="48px" height="48px" radius="9999px"/><div style="display:flex;flex-direction:column;gap:8px;width:180px"><x-skeleton height="12px" radius="6px"/><x-skeleton height="12px" width="70%" radius="6px"/></div></div></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Shimmer animation</span><div class="cmp-states__stage"><x-skeleton animation="shimmer" width="200px" height="80px" radius="12px"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">No animation</span><div class="cmp-states__stage"><x-skeleton animation="none" width="200px" height="16px" radius="6px"/></div></div>
    @endif
    @break

@case('spinner')
    @if($mode === 'preview')
        <x-spinner color="accent"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage"><x-spinner size="sm"/><x-spinner/><x-spinner size="lg"/><x-spinner size="xl"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Colors</span><div class="cmp-states__stage"><x-spinner color="current"/><x-spinner color="accent"/><x-spinner color="success"/><x-spinner color="warning"/><x-spinner color="danger"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">In a button</span><div class="cmp-states__stage"><x-button type="primary" disabled><x-spinner size="sm" color="current"/> Loading…</x-button></div></div>
    @endif
    @break

@case('table')
    @php($cols = [['field' => 'name', 'label' => 'Name'], ['field' => 'role', 'label' => 'Role'], ['field' => 'status', 'label' => 'Status']])
    @php($rows = [['name' => 'Alice Turner', 'role' => 'Admin', 'status' => 'Active'], ['name' => 'Bob Martin', 'role' => 'Editor', 'status' => 'Active'], ['name' => 'Chloe Vasquez', 'role' => 'Viewer', 'status' => 'Invited']])
    @if($mode === 'preview')
        <x-table :columns="$cols" :rows="$rows" style="max-width:360px"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Primary</span><div class="cmp-states__stage"><x-table :columns="$cols" :rows="$rows"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Secondary</span><div class="cmp-states__stage"><x-table variant="secondary" :columns="$cols" :rows="$rows"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sortable header</span><div class="cmp-states__stage"><x-table :columns="[['field' => 'name', 'label' => 'Name', 'sortable' => true], ['field' => 'role', 'label' => 'Role', 'sortable' => true]]" :rows="$rows"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Selected / disabled rows</span><div class="cmp-states__stage"><x-table :columns="$cols" :rows="[['name' => 'Alice Turner', 'role' => 'Admin', 'status' => 'Active', '_selected' => true], ['name' => 'Bob Martin', 'role' => 'Editor', 'status' => 'Active'], ['name' => 'Chloe Vasquez', 'role' => 'Viewer', 'status' => 'Invited', '_disabled' => true]]"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Empty</span><div class="cmp-states__stage"><x-table :columns="$cols" :rows="[]" empty="No members yet."/></div></div>
    @endif
    @break

@case('tag-group')
    @if($mode === 'preview')
        {{-- static snapshot: real <x-tag> renders inner <button>s that would nest in the card button --}}
        <span style="display:inline-flex;gap:6px"><x-chip type="accent" variant="soft">Design</x-chip><x-chip variant="soft">Engineering</x-chip><x-chip variant="soft">Marketing</x-chip></span>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Single selection</span><div class="cmp-states__stage"><x-tag-group name="single" label="Category">
            <x-tag value="a" selected>All</x-tag><x-tag value="b">Open</x-tag><x-tag value="c">Closed</x-tag>
        </x-tag-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Multiple + removable</span><div class="cmp-states__stage"><x-tag-group name="multi" label="Labels" selection-mode="multiple">
            <x-tag value="a" selected removable>Bug</x-tag><x-tag value="b" selected removable>Urgent</x-tag><x-tag value="c" removable>Docs</x-tag>
        </x-tag-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Sizes</span><div class="cmp-states__stage"><x-tag-group name="sizes" label="Sizes">
            <x-tag value="a" size="sm">Small</x-tag><x-tag value="b" size="md">Medium</x-tag><x-tag value="c" size="lg">Large</x-tag>
        </x-tag-group></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled tag</span><div class="cmp-states__stage"><x-tag-group name="disabled" label="State">
            <x-tag value="a" selected>Enabled</x-tag><x-tag value="b" disabled>Disabled</x-tag>
        </x-tag-group></div></div>
    @endif
    @break

@case('notice')
    @if($mode === 'preview')
        <x-notice inline title="We use cookies" icon="tb.outline.cookie" :dismissible="false">
            Cookies keep the site running smoothly.
            <x-slot:actions><x-button type="primary" size="small">Got it</x-button></x-slot:actions>
        </x-notice>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Variants (inline)</span><div class="cmp-states__stage" style="flex-direction:column;align-items:stretch">
            <x-notice inline title="Cookies" icon="tb.outline.cookie">We use cookies to keep the site running.</x-notice>
            <x-notice inline variant="accent" title="Push notifications">Get instant updates about important events.</x-notice>
            <x-notice inline variant="success" title="Subscribed">You will receive updates from now on.</x-notice>
            <x-notice inline variant="warning" title="Storage almost full">Free up space to keep uploading.</x-notice>
            <x-notice inline variant="danger" title="Payment failed">Update your billing details.</x-notice>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With actions</span><div class="cmp-states__stage" style="align-items:stretch">
            <x-notice inline variant="accent" title="Stay in the loop">
                Enable browser notifications to hear about new events.
                <x-slot:actions>
                    <x-button type="ghost" size="small">Not now</x-button>
                    <x-button type="primary" size="small">Enable</x-button>
                </x-slot:actions>
            </x-notice>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Anchored (live)</span><div class="cmp-states__stage">
            <x-button type="secondary" data-demo-notices='[{"icon":"cookie","title":"We use cookies","description":"Cookies keep the site running smoothly.","persist":"none","actions":[{"label":"Learn more","href":"#","variant":"ghost"},{"label":"Got it","variant":"primary"}]}]'>Cookie</x-button>
            <x-button type="secondary" data-demo-notices='[{"icon":"bell","title":"Stay in the loop","description":"Enable browser notifications to hear about new events.","persist":"none","actions":[{"label":"Not now","variant":"ghost"},{"label":"Enable","variant":"primary"}]}]'>Push</x-button>
            <x-button type="secondary" data-demo-notices='[{"variant":"accent","title":"Update available","description":"Reload to get the latest version.","persist":"none"}]'>Accent</x-button>
            <x-button type="secondary" data-demo-notices='[{"variant":"danger","placement":"top-end","title":"Payment failed","description":"Update your billing details to keep your subscription.","persist":"none"}]'>Top end</x-button>
            <x-button type="primary" data-demo-notices='[{"icon":"cookie","title":"We use cookies","description":"Cookies keep the site running smoothly.","persist":"none","actions":[{"label":"Learn more","href":"#","variant":"ghost"},{"label":"Got it","variant":"primary"}]},{"icon":"bell","title":"Stay in the loop","description":"Enable browser notifications to hear about new events.","persist":"none","actions":[{"label":"Not now","variant":"ghost"},{"label":"Enable","variant":"primary"}]},{"variant":"accent","title":"Accent notice","description":"Stacked in the same bottom-end region.","persist":"none"},{"variant":"success","title":"Success notice","description":"Stacked in the same bottom-end region.","persist":"none"},{"variant":"warning","title":"Warning notice","description":"Stacked in the same bottom-end region.","persist":"none"},{"variant":"danger","title":"Danger notice","description":"Stacked in the same bottom-end region.","persist":"none"}]'>Show all</x-button>
        </div></div>
    @endif
    @break

@case('toast')
    @if($mode === 'preview')
        <x-toast type="success" title="Saved" :dismissible="false">Your changes are live.</x-toast>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Variants (inline)</span><div class="cmp-states__stage" style="flex-direction:column;align-items:stretch">
            <x-toast type="default" title="Note">A neutral toast message.</x-toast>
            <x-toast type="accent" title="Update available">Reload to get the latest version.</x-toast>
            <x-toast type="success" title="Saved">Your changes are live.</x-toast>
            <x-toast type="warning" title="Careful">This action affects billing.</x-toast>
            <x-toast type="danger" title="Failed">We could not save your changes.</x-toast>
        </div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With action</span><div class="cmp-states__stage" style="align-items:stretch"><x-toast type="accent" title="File uploaded" action="Undo">document.pdf added to library.</x-toast></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Fire a live toast</span><div class="cmp-states__stage">
            <x-button type="secondary" data-demo-toast="success" data-demo-text="Saved successfully">Success</x-button>
            <x-button type="secondary" data-demo-toast="error" data-demo-text="Something went wrong">Error</x-button>
        </div></div>
    @endif
    @break

@case('tooltip')
    @if($mode === 'preview')
        <x-tooltip content="This is a tooltip"><span style="border-bottom:1px dashed currentColor;cursor:default">Hover me</span></x-tooltip>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">On a button</span><div class="cmp-states__stage"><x-tooltip content="Save your changes"><x-button type="secondary">Hover me</x-button></x-tooltip></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Placements</span><div class="cmp-states__stage"><x-tooltip content="Top" placement="top"><x-button type="secondary" size="sm">Top</x-button></x-tooltip><x-tooltip content="Right" placement="right"><x-button type="secondary" size="sm">Right</x-button></x-tooltip><x-tooltip content="Bottom" placement="bottom"><x-button type="secondary" size="sm">Bottom</x-button></x-tooltip><x-tooltip content="Left" placement="left"><x-button type="secondary" size="sm">Left</x-button></x-tooltip></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">On an icon</span><div class="cmp-states__stage"><x-tooltip content="More information"><x-icon path="sl.linear.info-circle" style="font-size:22px"/></x-tooltip></div></div>
    @endif
    @break

@case('typography')
    @if($mode === 'preview')
        <div style="text-align:left"><x-typography variant="h3">The quick brown fox</x-typography></div>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Headings</span><div class="cmp-states__stage" style="flex-direction:column;align-items:flex-start;gap:6px"><x-typography variant="h1">Heading 1</x-typography><x-typography variant="h2">Heading 2</x-typography><x-typography variant="h3">Heading 3</x-typography><x-typography variant="h4">Heading 4</x-typography><x-typography variant="h5">Heading 5</x-typography><x-typography variant="h6">Heading 6</x-typography></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Body</span><div class="cmp-states__stage" style="flex-direction:column;align-items:flex-start;gap:6px"><x-typography variant="body">Body — the quick brown fox jumps over the lazy dog.</x-typography><x-typography variant="body-sm">Body small — the quick brown fox.</x-typography><x-typography variant="body-xs">Body extra small — the quick brown fox.</x-typography></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Muted</span><div class="cmp-states__stage"><x-typography variant="body" color="muted">Muted secondary text.</x-typography></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Weights</span><div class="cmp-states__stage"><x-typography variant="body" weight="normal">Normal</x-typography><x-typography variant="body" weight="medium">Medium</x-typography><x-typography variant="body" weight="semibold">Semibold</x-typography><x-typography variant="body" weight="bold">Bold</x-typography></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Code</span><div class="cmp-states__stage"><x-typography variant="code">npm install @flute/ui</x-typography></div></div>
    @endif
    @break

@default
    <span class="cmp-states__na">—</span>
@endswitch

@if ($mode === 'states')
@push('scripts')
<script @nonce>
window.__fluteKitDemo || document.addEventListener('click', function (event) {
    var notices = event.target.closest('[data-demo-notices]');
    if (notices && window.NoticeKit) JSON.parse(notices.getAttribute('data-demo-notices')).forEach(function (o) { window.NoticeKit.show(o); });
    var toast = event.target.closest('[data-demo-toast]');
    if (toast && window.notyf) window.notyf[toast.getAttribute('data-demo-toast')](toast.getAttribute('data-demo-text'));
});
window.__fluteKitDemo = true;
</script>
@endpush
@endif
