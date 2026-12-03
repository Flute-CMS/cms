<p class="cd__lead">A group of selectable, removable tags for filtering and multi-value selection.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <x-tag-group name="tags-basic" label="Tags">
            <x-tag><x-icon path="tb.outline.news" /> News</x-tag>
            <x-tag><x-icon path="sl.linear.global" /> Travel</x-tag>
            <x-tag><x-icon path="sl.linear.rocket" /> Gaming</x-tag>
            <x-tag><x-icon path="sl.linear.bag-4" /> Shopping</x-tag>
        </x-tag-group>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-basic" label="Tags"&gt;
    &lt;x-tag&gt;&lt;x-icon path="tb.outline.news" /&gt; News&lt;/x-tag&gt;
    &lt;x-tag&gt;&lt;x-icon path="sl.linear.global" /&gt; Travel&lt;/x-tag&gt;
    &lt;x-tag&gt;&lt;x-icon path="sl.linear.rocket" /&gt; Gaming&lt;/x-tag&gt;
    &lt;x-tag&gt;&lt;x-icon path="sl.linear.bag-4" /&gt; Shopping&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Selection Modes</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:32px">
            <x-tag-group name="tags-single" label="Single Selection" selection-mode="single" description="Choose one category">
                <x-tag selected>News</x-tag>
                <x-tag>Travel</x-tag>
                <x-tag>Gaming</x-tag>
                <x-tag>Shopping</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-multi" label="Multiple Selection" selection-mode="multiple" description="Choose multiple categories">
                <x-tag selected>News</x-tag>
                <x-tag selected>Travel</x-tag>
                <x-tag>Gaming</x-tag>
                <x-tag>Shopping</x-tag>
            </x-tag-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-single" label="Single Selection" selection-mode="single"&gt;
    &lt;x-tag selected&gt;News&lt;/x-tag&gt;
    &lt;x-tag&gt;Travel&lt;/x-tag&gt;
&lt;/x-tag-group&gt;

&lt;x-tag-group name="tags-multi" label="Multiple Selection" selection-mode="multiple"&gt;
    &lt;x-tag selected&gt;News&lt;/x-tag&gt;
    &lt;x-tag selected&gt;Travel&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:32px">
            <x-tag-group name="tags-var-default" label="Default">
                <x-tag variant="default">News</x-tag>
                <x-tag variant="default">Travel</x-tag>
                <x-tag variant="default">Gaming</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-var-surface" label="Surface">
                <x-tag variant="surface">News</x-tag>
                <x-tag variant="surface">Travel</x-tag>
                <x-tag variant="surface">Gaming</x-tag>
            </x-tag-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tag variant="default"&gt;News&lt;/x-tag&gt;
&lt;x-tag variant="surface"&gt;News&lt;/x-tag&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <x-tag-group name="tags-sm" label="Small">
                <x-tag size="sm">News</x-tag>
                <x-tag size="sm">Travel</x-tag>
                <x-tag size="sm">Gaming</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-md" label="Medium">
                <x-tag size="md">News</x-tag>
                <x-tag size="md">Travel</x-tag>
                <x-tag size="md">Gaming</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-lg" label="Large">
                <x-tag size="lg">News</x-tag>
                <x-tag size="lg">Travel</x-tag>
                <x-tag size="lg">Gaming</x-tag>
            </x-tag-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tag size="sm"&gt;News&lt;/x-tag&gt;
&lt;x-tag size="md"&gt;News&lt;/x-tag&gt;
&lt;x-tag size="lg"&gt;News&lt;/x-tag&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage">
        <x-tag-group name="tags-controlled" label="Categories (controlled)" selection-mode="multiple" description="Selected: News, Travel">
            <x-tag selected>News</x-tag>
            <x-tag selected>Travel</x-tag>
            <x-tag>Gaming</x-tag>
            <x-tag>Shopping</x-tag>
        </x-tag-group>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-controlled" label="Categories (controlled)"
    selection-mode="multiple" description="Selected: News, Travel"&gt;
    &lt;x-tag selected&gt;News&lt;/x-tag&gt;
    &lt;x-tag selected&gt;Travel&lt;/x-tag&gt;
    &lt;x-tag&gt;Gaming&lt;/x-tag&gt;
    &lt;x-tag&gt;Shopping&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <x-tag-group name="tags-disabled" label="Disabled Tags" description="Some tags are disabled">
                <x-tag disabled>News</x-tag>
                <x-tag>Travel</x-tag>
                <x-tag disabled>Gaming</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-disabled-all" label="Disabled Group" description="Whole group disabled" disabled>
                <x-tag>News</x-tag>
                <x-tag>Travel</x-tag>
                <x-tag>Gaming</x-tag>
            </x-tag-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-disabled" label="Disabled Tags"&gt;
    &lt;x-tag disabled&gt;News&lt;/x-tag&gt;
    &lt;x-tag&gt;Travel&lt;/x-tag&gt;
&lt;/x-tag-group&gt;

&lt;x-tag-group name="tags-disabled-all" label="Disabled Group" disabled&gt;
    &lt;x-tag&gt;News&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Prefix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:32px">
            <x-tag-group name="tags-prefix-icons" label="With Icons" description="Tags with icons">
                <x-tag><x-icon path="tb.outline.news" /> News</x-tag>
                <x-tag><x-icon path="sl.linear.global" /> Travel</x-tag>
                <x-tag><x-icon path="sl.linear.rocket" /> Gaming</x-tag>
                <x-tag><x-icon path="sl.linear.bag-4" /> Shopping</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-prefix-avatars" label="With Avatars" description="Tags with avatars">
                <x-tag><x-avatar size="sm" fallback="F" /> Fred</x-tag>
                <x-tag><x-avatar size="sm" fallback="M" variant="success" /> Michael</x-tag>
                <x-tag><x-avatar size="sm" fallback="J" variant="accent" /> Jane</x-tag>
            </x-tag-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tag&gt;&lt;x-icon path="tb.outline.news" /&gt; News&lt;/x-tag&gt;

&lt;x-tag&gt;&lt;x-avatar size="sm" fallback="F" /&gt; Fred&lt;/x-tag&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Remove Button</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:32px">
            <x-tag-group name="tags-remove" label="Removable Tags" description="Click the X to remove tags">
                <x-tag removable>News</x-tag>
                <x-tag removable>Travel</x-tag>
                <x-tag removable>Gaming</x-tag>
                <x-tag removable>Shopping</x-tag>
            </x-tag-group>
            <x-tag-group name="tags-remove-fw" label="Frameworks" description="Removable framework tags">
                <x-tag removable>React</x-tag>
                <x-tag removable>Vue</x-tag>
                <x-tag removable>Angular</x-tag>
                <x-tag removable>Svelte</x-tag>
            </x-tag-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-remove" label="Removable Tags"&gt;
    &lt;x-tag removable&gt;News&lt;/x-tag&gt;
    &lt;x-tag removable&gt;Travel&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With List Data</h2>
    <div class="cd-example__stage">
        <x-tag-group name="tags-team" label="Team Members" selection-mode="multiple" description="Select team members for your project">
            <x-tag selected removable><x-avatar size="sm" fallback="F" /> Fred</x-tag>
            <x-tag selected removable><x-avatar size="sm" fallback="M" variant="success" /> Michael</x-tag>
            <x-tag removable><x-avatar size="sm" fallback="J" variant="accent" /> Jane</x-tag>
            <x-tag removable><x-avatar size="sm" fallback="A" variant="danger" /> Alice</x-tag>
            <x-tag removable><x-avatar size="sm" fallback="B" variant="warning" /> Bob</x-tag>
        </x-tag-group>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-team" label="Team Members" selection-mode="multiple"&gt;
    &lt;x-tag selected removable&gt;&lt;x-avatar size="sm" fallback="F" /&gt; Fred&lt;/x-tag&gt;
    &lt;x-tag removable&gt;&lt;x-avatar size="sm" fallback="J" variant="accent" /&gt; Jane&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Error Message</h2>
    <div class="cd-example__stage">
        <x-tag-group name="tags-error" label="Amenities" selection-mode="multiple" required
            description="Select at least one category" error="Please select at least one category">
            <x-tag>Laundry</x-tag>
            <x-tag>Fitness center</x-tag>
            <x-tag>Parking</x-tag>
            <x-tag>Swimming pool</x-tag>
            <x-tag>Breakfast</x-tag>
        </x-tag-group>
    </div>
<pre class="cd-code"><code>&lt;x-tag-group name="tags-error" label="Amenities" selection-mode="multiple" required
    description="Select at least one category"
    error="Please select at least one category"&gt;
    &lt;x-tag&gt;Laundry&lt;/x-tag&gt;
    &lt;x-tag&gt;Fitness center&lt;/x-tag&gt;
&lt;/x-tag-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <h3 class="cd-example__title" style="font-size:15px">TagGroup <code>&lt;x-tag-group&gt;</code></h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Field name; emits selected values as a hidden input</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Group label</td></tr>
            <tr><td><code>selectionMode</code></td><td><code>single | multiple</code></td><td><code>single</code></td><td>How many tags can be selected</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text below the tags</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td>—</td><td>Error message; marks the field invalid</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether a selection is required</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole group</td></tr>
        </tbody>
    </table>
    <h3 class="cd-example__title" style="font-size:15px">Tag <code>&lt;x-tag&gt;</code></h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>selected</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the tag starts selected</td></tr>
            <tr><td><code>removable</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Show a remove (X) button</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td><code>md</code></td><td>Tag size</td></tr>
            <tr><td><code>variant</code></td><td><code>default | surface</code></td><td><code>default</code></td><td>Visual style</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Value submitted when the tag is selected</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the tag is disabled</td></tr>
        </tbody>
    </table>
</div>
