@switch($settings['slot'] ?? 'actions')
    @case('logo')
        <div class="navbar__widgets" data-navbar-widget>@include('studio::shell.stack', ['name' => 'navbar-logo'])</div>
    @break

    @case('logo-bare')
        @include('studio::shell.stack', ['name' => 'navbar-logo'])
    @break

    @default
        @include('flute::components.header.items', ['items' => \Flute\Core\Modules\Studio\Shell\Blocks\ShellWidgets::items()])
        @auth
            @if (!config('app.maintenance_mode') || user()->can('admin.pages'))
                <li class="navbar__action-widgets" data-navbar-widget>@include('studio::shell.stack', ['name' => 'navbar-actions'])</li>
            @endif
        @else
            @include('studio::shell.stack', ['name' => 'navbar-actions-guest'])
        @endauth
@endswitch
