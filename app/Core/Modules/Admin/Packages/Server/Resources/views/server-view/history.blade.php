@php
    /**
     * Peaks per period; hours nobody watched are gaps, not zeros.
     *
     * @var int $server server id
     * @var int $max server slots, 0 = unknown
     * @var string $period default period: the narrowest one holding the newest sample
     */
@endphp
<x-admin::chart-card
    title="admin-server.page.history_chart"
    source="server.players"
    :params="['server' => $server, 'max' => $max]"
    :periods="['24h', '7d', '30d', '90d', 'custom']"
    :period="$period ?? '24h'"
    :chart="['type' => 'bar', 'yAxis' => false, 'label' => __('admin-server.page.history_chart')]"
    :note="__('admin-server.page.history_note')"
    key="server-players"
    :url-state="true" />
