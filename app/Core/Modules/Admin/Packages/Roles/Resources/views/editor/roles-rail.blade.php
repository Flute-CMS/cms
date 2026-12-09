@php
    /** @var \Flute\Core\Database\Entities\Role[] $roles */
    /** @var int|null $selectedId */
    /** @var array<int,int> $members */
    /** @var bool $canWrite */
    /** @var bool $discord */
    /** @var bool $discordActive */
    /** @var string $defaultRole */
    $members = $members ?? [];
@endphp
<aside class="flute-roles-rail" data-roles-rail aria-label="{{ __('admin-roles.editor.rail_title') }}">
    @if(count($roles) > 8)
        <label class="flute-roles-search">
            <x-icon path="sl.linear.magnifer" />
            <input type="search" data-roles-search placeholder="{{ __('admin-roles.editor.search_roles') }}" aria-label="{{ __('admin-roles.editor.search_roles') }}" autocomplete="off">
        </label>
    @endif

    @if($canWrite)
        <button type="button" class="flute-roles-rail__row flute-roles-rail__row--create" data-flute-surface-open="roles.create" data-surface-params='{"type":"modal"}'>
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-roles.editor.new_role_row') }}</span>
        </button>
    @endif
    <div class="sortable-container" data-container-key="roles-rail" data-max-levels="1">
        <ol class="flute-roles-rail__list" @if($canWrite) data-sortable data-sortable-row data-sortable-group="roles-rail" @endif>
            @foreach($roles as $role)
                @php
                    $dot = \Flute\Admin\UI\Support\PickerSources::color($role->color);
                    $count = $members[$role->id] ?? 0;
                @endphp
                <li
                    class="sortable-list-item flute-roles-rail__item {{ $selectedId === $role->id ? 'is-active' : '' }}"
                    data-id="{{ $role->id }}"
                    data-role-id="{{ $role->id }}"
                    data-role-name="{{ mb_strtolower($role->name) }}"
                >
                    {{-- Pane comes in the response body: too big for an HX-Trigger header. --}}
                    <a
                        class="flute-roles-rail__select"
                        href="{{ url('/admin/roles?role=' . $role->id) }}"
                        hx-get="{{ url('/admin/ui/surface?_surface=roles.permission-pane&id=' . $role->id) }}"
                        hx-target="#roles-editor-pane"
                        hx-swap="outerHTML"
                        hx-push-url="{{ url('/admin/roles?role=' . $role->id) }}"
                        @if($selectedId === $role->id) aria-current="true" @endif
                        @if($canWrite && count($roles) > 1) aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown" @endif
                    >
                        <span class="flute-roles-rail__dot" @if($dot) style="--role-color: {{ $dot }}" @endif></span>
                        <span class="flute-roles-rail__name">{{ $role->name }}</span>
                        <span class="flute-roles-rail__count" data-members-total data-tooltip="{{ __('admin-roles.editor.member_count', ['count' => $count]) }}">{{ $count }}</span>
                        @if($canWrite && count($roles) > 1)
                            <span class="flute-roles-rail__grip" aria-hidden="true" data-tooltip="{{ __('admin-roles.editor.reorder_hint') }}"><x-icon path="sl.linear.hamburger-menu" /></span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ol>
    </div>
    <p class="flute-roles-rail__empty" data-roles-search-empty hidden>{{ __('admin-roles.editor.search_empty') }}</p>

    @if($discord)
        <a class="flute-roles-rail__row {{ $discordActive ? 'is-active' : '' }}" href="{{ url('/admin/roles?view=discord') }}">
            <x-icon path="si.brands.discord" />
            <span>{{ __('admin-roles.editor.discord_row') }}</span>
        </a>
    @endif
</aside>

<script src="@at('Core/Modules/Admin/Packages/Roles/Resources/assets/js/roles-editor.js', true)" defer @nonce></script>
