@php($team = [
    ['name' => 'Kate Moore', 'role' => 'CEO', 'status' => 'Active', 'email' => 'kate@acme.com'],
    ['name' => 'John Smith', 'role' => 'CTO', 'status' => 'Active', 'email' => 'john@acme.com'],
    ['name' => 'Sara Johnson', 'role' => 'CMO', 'status' => 'On Leave', 'email' => 'sara@acme.com'],
    ['name' => 'Michael Brown', 'role' => 'CFO', 'status' => 'Active', 'email' => 'michael@acme.com'],
])
@php($cols = [
    ['label' => 'Name', 'field' => 'name'],
    ['label' => 'Role', 'field' => 'role'],
    ['label' => 'Status', 'field' => 'status'],
    ['label' => 'Email', 'field' => 'email'],
])
<p class="cd__lead">Tables display structured data in rows and columns with support for sorting, selection, column resizing, and pagination.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-table :columns="$cols" :rows="$team" />
    </div>
<pre class="cd-code"><code>@@php($cols = [
    ['label' =&gt; 'Name', 'field' =&gt; 'name'],
    ['label' =&gt; 'Role', 'field' =&gt; 'role'],
    ['label' =&gt; 'Status', 'field' =&gt; 'status'],
    ['label' =&gt; 'Email', 'field' =&gt; 'email'],
])
@@php($team = [
    ['name' =&gt; 'Kate Moore', 'role' =&gt; 'CEO', 'status' =&gt; 'Active', 'email' =&gt; 'kate@acme.com'],
    // ...
])
&lt;x-table :columns="$cols" :rows="$team" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Secondary Variant</h2>
    <div class="cd-example__stage" style="display:block">
        <x-table variant="secondary" :columns="$cols" :rows="$team" />
    </div>
<pre class="cd-code"><code>&lt;x-table variant="secondary" :columns="$cols" :rows="$team" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sorting</h2>
    <div class="cd-example__stage" style="display:block">
        @php($sortCols = array_map(fn($c) => $c + ['sortable' => true], $cols))
        <x-table :columns="$sortCols" :rows="$team" />
    </div>
<pre class="cd-code"><code>@@php($cols = [
    ['label' =&gt; 'Name', 'field' =&gt; 'name', 'sortable' =&gt; true],
    ['label' =&gt; 'Role', 'field' =&gt; 'role', 'sortable' =&gt; true],
    // ...
])
&lt;x-table :columns="$cols" :rows="$team" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Selection</h2>
    <div class="cd-example__stage" style="display:block">
        <x-table>
            <x-slot:head>
                <thead class="table__header"><tr>
                    <th class="table__column" style="padding-right:0"><x-checkbox aria-label="Select all" /></th>
                    <th class="table__column">Name</th>
                    <th class="table__column">Role</th>
                    <th class="table__column">Status</th>
                    <th class="table__column">Email</th>
                </tr></thead>
            </x-slot:head>
            <x-slot:body>
                <tbody class="table__body">
                    @foreach($team as $i => $p)
                        <tr class="table__row" @if($i === 1) data-selected="true" @endif>
                            <td class="table__cell" style="padding-right:0"><x-checkbox aria-label="Select row" :checked="$i === 1" variant="secondary" /></td>
                            <td class="table__cell">{{ $p['name'] }}</td>
                            <td class="table__cell">{{ $p['role'] }}</td>
                            <td class="table__cell">{{ $p['status'] }}</td>
                            <td class="table__cell">{{ $p['email'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-slot:body>
        </x-table>
    </div>
<pre class="cd-code"><code>&lt;x-table&gt;
    &lt;x-slot:head&gt;&lt;thead class="table__header"&gt;&lt;tr&gt;
        &lt;th class="table__column"&gt;&lt;x-checkbox aria-label="Select all" /&gt;&lt;/th&gt;
        &lt;th class="table__column"&gt;Name&lt;/th&gt; ...
    &lt;/tr&gt;&lt;/thead&gt;&lt;/x-slot:head&gt;
    &lt;x-slot:body&gt;&lt;tbody class="table__body"&gt;
        &lt;tr class="table__row" data-selected="true"&gt;
            &lt;td class="table__cell"&gt;&lt;x-checkbox checked variant="secondary" /&gt;&lt;/td&gt;
            &lt;td class="table__cell"&gt;Kate Moore&lt;/td&gt; ...
        &lt;/tr&gt;
    &lt;/tbody&gt;&lt;/x-slot:body&gt;
&lt;/x-table&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Cells</h2>
    <div class="cd-example__stage" style="display:block">
        @php($members = [
            ['id' => '4586932', 'name' => 'Kate Moore', 'email' => 'kate@acme.com', 'role' => 'Chief Executive Officer', 'status' => 'Active', 'color' => 'danger'],
            ['id' => '5273849', 'name' => 'John Smith', 'email' => 'john@acme.com', 'role' => 'Chief Technology Officer', 'status' => 'Active', 'color' => 'success'],
            ['id' => '7492836', 'name' => 'Sara Johnson', 'email' => 'sara@acme.com', 'role' => 'Chief Marketing Officer', 'status' => 'On Leave', 'color' => 'accent'],
        ])
        @php($statusChip = ['Active' => 'success', 'Inactive' => 'danger', 'On Leave' => 'warning'])
        <x-table>
            <x-slot:head>
                <thead class="table__header"><tr>
                    <th class="table__column">Worker ID</th>
                    <th class="table__column">Member</th>
                    <th class="table__column">Role</th>
                    <th class="table__column">Status</th>
                    <th class="table__column" style="text-align:end">Actions</th>
                </tr></thead>
            </x-slot:head>
            <x-slot:body>
                <tbody class="table__body">
                    @foreach($members as $m)
                        <tr class="table__row">
                            <td class="table__cell" style="font-weight:500">#{{ $m['id'] }}</td>
                            <td class="table__cell">
                                <div style="display:flex;align-items:center;gap:12px">
                                    <x-avatar size="sm" :variant="$m['color']" :fallback="collect(explode(' ', $m['name']))->map(fn($n) => $n[0])->implode('')" />
                                    <div style="display:flex;flex-direction:column">
                                        <span style="font-size:12px">{{ $m['name'] }}</span>
                                        <span style="font-size:12px;opacity:.6">{{ $m['email'] }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="table__cell">{{ $m['role'] }}</td>
                            <td class="table__cell"><x-chip :type="$statusChip[$m['status']]" variant="soft" size="sm">{{ $m['status'] }}</x-chip></td>
                            <td class="table__cell">
                                <div style="display:flex;align-items:center;gap:4px;justify-content:flex-end">
                                    <x-button icon-only size="sm" type="tertiary"><x-icon path="sl.linear.eye" /></x-button>
                                    <x-button icon-only size="sm" type="tertiary"><x-icon path="sl.linear.pen" /></x-button>
                                    <x-button icon-only size="sm" type="danger-soft"><x-icon path="sl.linear.trash-bin-minimalistic" /></x-button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-slot:body>
        </x-table>
    </div>
<pre class="cd-code"><code>&lt;td class="table__cell"&gt;
    &lt;x-avatar size="sm" variant="danger" fallback="KM" /&gt;
&lt;/td&gt;
&lt;td class="table__cell"&gt;
    &lt;x-chip type="success" variant="soft" size="sm"&gt;Active&lt;/x-chip&gt;
&lt;/td&gt;
&lt;td class="table__cell"&gt;
    &lt;x-button icon-only size="sm" type="tertiary"&gt;&lt;x-icon path="sl.linear.eye" /&gt;&lt;/x-button&gt;
    &lt;x-button icon-only size="sm" type="danger-soft"&gt;&lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt;&lt;/x-button&gt;
&lt;/td&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Expandable Rows</h2>
    <div class="cd-example__stage" style="display:block">
        @php($files = [
            ['name' => 'Documents', 'type' => 'Directory', 'date' => '10/20/2025', '_level' => 1],
            ['name' => 'Project', 'type' => 'Directory', 'date' => '8/2/2025', '_level' => 2],
            ['name' => 'Weekly Report', 'type' => 'File', 'date' => '7/10/2025', '_level' => 3],
            ['name' => 'Budget', 'type' => 'File', 'date' => '8/20/2025', '_level' => 3],
            ['name' => 'Photos', 'type' => 'Directory', 'date' => '2/3/2026', '_level' => 1],
            ['name' => 'Image 1', 'type' => 'File', 'date' => '1/23/2026', '_level' => 2],
            ['name' => 'Image 2', 'type' => 'File', 'date' => '2/3/2026', '_level' => 2],
        ])
        @php($fileCols = [
            ['label' => 'Name', 'field' => 'name', 'tree' => true, 'raw' => true],
            ['label' => 'Type', 'field' => 'type'],
            ['label' => 'Date Modified', 'field' => 'date'],
        ])
        <x-table :columns="$fileCols" :rows="$files" />
    </div>
<pre class="cd-code"><code>@@php($files = [
    ['name' =&gt; 'Documents', 'type' =&gt; 'Directory', 'date' =&gt; '10/20/2025', '_level' =&gt; 1],
    ['name' =&gt; 'Project', 'type' =&gt; 'Directory', 'date' =&gt; '8/2/2025', '_level' =&gt; 2],
    ['name' =&gt; 'Weekly Report', 'type' =&gt; 'File', 'date' =&gt; '7/10/2025', '_level' =&gt; 3],
    // ...
])
&lt;x-table :columns="[
    ['label' =&gt; 'Name', 'field' =&gt; 'name', 'tree' =&gt; true],
    ['label' =&gt; 'Type', 'field' =&gt; 'type'],
    ['label' =&gt; 'Date Modified', 'field' =&gt; 'date'],
]" :rows="$files" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Pagination</h2>
    <div class="cd-example__stage" style="display:block">
        <x-table :columns="$cols" :rows="$team">
            <x-slot:footer>
                <x-pagination :page="1" :total-pages="2" size="sm" summary="1 to 4 of 8 results" />
            </x-slot:footer>
        </x-table>
    </div>
<pre class="cd-code"><code>&lt;x-table :columns="$cols" :rows="$team"&gt;
    &lt;x-slot:footer&gt;
        &lt;x-pagination :page="1" :total-pages="2" size="sm" summary="1 to 4 of 8 results" /&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-table&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Column Resizing</h2>
    <div class="cd-example__stage" style="display:block">
        @php($resizeCols = [
            ['label' => 'Name', 'field' => 'name', 'resizable' => true],
            ['label' => 'Role', 'field' => 'role', 'resizable' => true],
            ['label' => 'Status', 'field' => 'status', 'resizable' => true],
            ['label' => 'Email', 'field' => 'email'],
        ])
        <x-table :columns="$resizeCols" :rows="$team" />
    </div>
<pre class="cd-code"><code>&lt;x-table :columns="[
    ['label' =&gt; 'Name', 'field' =&gt; 'name', 'resizable' =&gt; true],
    ['label' =&gt; 'Role', 'field' =&gt; 'role', 'resizable' =&gt; true],
    ['label' =&gt; 'Status', 'field' =&gt; 'status', 'resizable' =&gt; true],
    ['label' =&gt; 'Email', 'field' =&gt; 'email'],
]" :rows="$team" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Empty State</h2>
    <div class="cd-example__stage" style="display:block">
        <x-table :columns="$cols" :rows="[]">
            <x-slot:empty>
                <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;padding:32px 0;text-align:center">
                    <x-icon path="sl.linear.inbox" style="opacity:.5" />
                    <span style="font-size:14px;opacity:.6">No results found</span>
                </div>
            </x-slot:empty>
        </x-table>
    </div>
<pre class="cd-code"><code>&lt;x-table :columns="$cols" :rows="[]"&gt;
    &lt;x-slot:empty&gt;
        &lt;x-icon path="sl.linear.inbox" /&gt;
        &lt;span&gt;No results found&lt;/span&gt;
    &lt;/x-slot:empty&gt;
&lt;/x-table&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Async Loading</h2>
    <div class="cd-example__stage" style="display:block">
        <x-table :columns="$cols" :rows="$team">
            <x-slot:loadMore>
                <x-spinner size="md" />
            </x-slot:loadMore>
        </x-table>
    </div>
<pre class="cd-code"><code>&lt;x-table :columns="$cols" :rows="$team"&gt;
    &lt;x-slot:loadMore&gt;
        &lt;x-spinner size="md" /&gt;
    &lt;/x-slot:loadMore&gt;
&lt;/x-table&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Primary has a gray container; secondary is flat with standalone headers</td></tr>
            <tr><td><code>columns</code></td><td><code>array</code></td><td><code>[]</code></td><td>Column defs: <code>label</code>, <code>field</code>, <code>sortable</code>, <code>resizable</code>, <code>tree</code>, <code>raw</code></td></tr>
            <tr><td><code>rows</code></td><td><code>array</code></td><td><code>[]</code></td><td>Row data keyed by column <code>field</code>; meta keys <code>_level</code>, <code>_selected</code>, <code>_disabled</code></td></tr>
            <tr><td><code>caption</code></td><td><code>string</code></td><td>—</td><td>Table caption</td></tr>
            <tr><td><code>empty</code></td><td><code>string | slot</code></td><td>—</td><td>Content shown when there are no rows</td></tr>
            <tr><td><code>resizable</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Enable the resizable container wrapper</td></tr>
            <tr><td><code>resizeLabel</code></td><td><code>string</code></td><td>—</td><td>Accessible label for resize handles</td></tr>
            <tr><td><code>head / body / foot</code></td><td><code>slot</code></td><td>—</td><td>Hand-written <code>&lt;thead&gt;/&lt;tbody&gt;/&lt;tfoot&gt;</code> for custom cells</td></tr>
            <tr><td><code>footer</code></td><td><code>slot</code></td><td>—</td><td>Footer area below the table (e.g. pagination)</td></tr>
            <tr><td><code>loadMore</code></td><td><code>slot</code></td><td>—</td><td>Sentinel row content for infinite scroll (e.g. spinner)</td></tr>
        </tbody>
    </table>
</div>
