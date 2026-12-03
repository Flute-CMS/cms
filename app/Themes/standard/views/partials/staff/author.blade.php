{{-- Who the record is about when that account has no player: $author = the site user. --}}
@php($profile = $author->profileUrlForViewer())
<div class="staff-strip">
    <x-avatar :src="$author->getAvatarUrl()" alt="" :fallback="mb_strtoupper(mb_substr((string) $author->name, 0, 1))" />
    <div class="staff-strip__who">
        <h3 class="staff-strip__name">@if ($profile !== null)<a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" href="{{ $profile }}">{{ $author->name }}</a>@else{{ $author->name }}@endif</h3>
        <p class="staff__meta staff-strip__key">@t('staff.author.no_player')</p>
    </div>
</div>
<x-card-lines :user="$author" class="staff-author__lines" />
