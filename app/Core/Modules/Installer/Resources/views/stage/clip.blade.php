<figure class="shot">
    <video data-clip muted loop playsinline preload="none" @if ($poster) poster="@asset($poster)" @endif>
        @if ($clip['webm'])<source src="@asset($clip['webm'])" type="video/webm">@endif
        @if ($clip['mp4'])<source src="@asset($clip['mp4'])" type="video/mp4">@endif
    </video>
</figure>
