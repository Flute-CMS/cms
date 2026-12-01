        window.FluteShellNotifs = {
            {{-- Prefix only: the runtime appends /feed, /read-all, /{id}/read. --}}
            base: {!! json_encode((string) url('/admin/notifications')) !!},
            site: {!! json_encode((string) url('/')) !!},
            poll: 60000
        };
        @include('admin-ui::shell.partials.ai-config')
