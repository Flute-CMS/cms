@php
    $rows = $rows ?? [];
    $empty = $empty ?? 'Empty';
@endphp
<h3>{{ $title }}</h3>
@if(empty($rows))
    <div class="empty"><p>{{ $empty }}</p></div>
@else
    <table>
        <thead><tr><th style="width:220px;">Key</th><th>Value</th></tr></thead>
        <tbody>
        @foreach($rows as $k => $v)
            <tr>
                <th>{{ $k }}</th>
                <td><span class="font-normal">{{ is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
