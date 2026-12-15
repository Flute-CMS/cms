@php
    /** @var \Flute\Core\Database\Entities\Role|null $role */
    /** @var string $tab */
    /** @var array{rows: array, total: int, canAssign: bool} $members */
    /** @var array{default?: bool, lastOwner?: bool, owner?: bool} $flags */
    /** @var bool $canWrite */
    /** @var string $displayHtml */
    /** @var string $addMemberHtml */
    $tabs = \Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter::TABS;
    $protected = !empty($flags['default']) || !empty($flags['lastOwner']);
@endphp
<section
    id="roles-editor-pane"
    class="flute-role-pane"
    data-flute-component="roles-editor-pane"
    data-role-id="{{ $role?->id }}"
    data-tab="{{ $tab }}"
>
    @if($role === null)
        <p class="flute-role-pane__empty">{{ __('admin-roles.editor.select_prompt') }}</p>
    @else
        @php $dot = \Flute\Admin\UI\Support\PickerSources::color($role->color); @endphp
        <form
            id="roles-role-form"
            class="flute-role-form"
            data-flute-form="roles-role-form"
            @if($canWrite) data-dirty-guard @endif
            action="{{ url('/admin/roles?_action=updateRole') }}"
            method="post"
            novalidate
            data-msg-required="{{ __('validator.required') }}"
        >
            <input type="hidden" name="id" value="{{ $role->id }}">
            <fieldset class="flute-role-form__set" @disabled(!$canWrite)>
                <header class="flute-role-pane__head">
                    <button type="button" class="flute-role-pane__back" data-roles-back>
                        <x-icon path="sl.linear.alt-arrow-left" />
                        <span>{{ __('admin-roles.editor.back') }}</span>
                    </button>
                    <div class="flute-role-pane__title">
                        <button
                            type="button"
                            class="flute-roles-rail__dot flute-role-pane__swatch"
                            data-role-color-jump
                            @if($dot) style="--role-color: {{ $dot }}" @endif
                            aria-label="{{ __('admin-roles.fields.color.label') }}"
                            data-tooltip="{{ __('admin-roles.fields.color.label') }}"
                        ></button>
                        <input
                            class="flute-role-pane__name"
                            name="name"
                            value="{{ $role->name }}"
                            maxlength="255"
                            required
                            autocomplete="off"
                            placeholder="{{ __('admin-roles.fields.name.label') }}"
                            data-tooltip="{{ __('admin-roles.editor.rename_hint') }}"
                            aria-label="{{ __('admin-roles.fields.name.label') }}"
                        >
                        @if($canWrite && !$protected)
                            <x-admin::more-menu :items="[[
                                'label' => 'admin-roles.buttons.delete',
                                'icon' => 'sl.linear.trash-bin-trash',
                                'action' => 'deleteRole',
                                'rowId' => $role->id,
                                'confirm' => 'admin-roles.modal.delete.confirm',
                                'danger' => true,
                            ]]" />
                        @endif
                    </div>
                    <p class="flute-field__error" data-field-error="name" hidden></p>
                    <p class="flute-role-pane__meta">
                        <span data-members-label>{{ __('admin-roles.editor.member_count', ['count' => $members['total']]) }}</span>
                        @if(!empty($flags['owner']))
                            <span>· {{ __('admin-roles.editor.full_access') }}</span>
                        @endif
                        @if(!empty($flags['default']))
                            <span>· {{ __('admin-roles.protect.default_badge') }}</span>
                        @endif
                    </p>
                </header>

                <nav class="flute-list-tabs flute-role-pane__tabs" role="tablist">
                    @foreach($tabs as $key)
                        <button
                            type="button"
                            role="tab"
                            class="flute-list-tabs__tab {{ $tab === $key ? 'is-active' : '' }}"
                            data-role-tab="{{ $key }}"
                            aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                            aria-controls="role-tab-{{ $key }}"
                        >
                            <span>{{ __('admin-roles.tabs.' . $key) }}</span>
                            @if($key === 'members')
                                <span class="flute-list-tabs__count" data-members-total>{{ $members['total'] }}</span>
                            @endif
                        </button>
                    @endforeach
                </nav>

                <div class="flute-role-pane__panel" id="role-tab-display" role="tabpanel" @if($tab !== 'display') hidden @endif>
                    {!! $displayHtml !!}
                </div>
                <div class="flute-role-pane__panel" id="role-tab-permissions" role="tabpanel" @if($tab !== 'permissions') hidden @endif>
                    @include('admin-roles::editor.permissions-tab')
                </div>
            </fieldset>
        </form>

        <div class="flute-role-pane__panel" id="role-tab-members" role="tabpanel" @if($tab !== 'members') hidden @endif>
            @if($members['canAssign'])
                <div class="flute-role-members__add">
                    {!! $addMemberHtml !!}
                </div>
            @endif
            @include('admin-roles::editor.members-list', ['role' => $role, 'members' => $members])
        </div>
    @endif
</section>
