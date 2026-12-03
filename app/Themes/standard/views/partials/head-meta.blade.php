{{-- Document-level meta every layout needs. Page-specific meta (og:*, auth state)
     stays in the layout that owns it. --}}
<meta charset="UTF-8">
<meta http-equiv="X-UA-Compatible" content="ie=edge">
<meta name="viewport"
    content="minimum-scale=1, initial-scale=1, width=device-width, shrink-to-fit=no, viewport-fit=cover">
<meta name="view-transition" content="same-origin">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="wire_url" content="{{ route('wire.action') }}">
