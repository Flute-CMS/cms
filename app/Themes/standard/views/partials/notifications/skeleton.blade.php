@for ($i = 0; $i < ($rows ?? 3); $i++)
    <div class="notif-skeleton">
        <x-skeleton class="notif-skeleton__icon" />
        <div class="notif-skeleton__body">
            <x-skeleton width="52%" height="12px" radius="100px" />
            <x-skeleton width="78%" height="10px" radius="100px" />
        </div>
    </div>
@endfor
