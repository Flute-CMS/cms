@php
    /**
     * Servers linked to another site server are listed but cannot be picked.
     *
     * @var list<array<string, mixed>> $rows
     * @var ?string $match   external_id matched by address
     * @var ?string $current panel_identifier this server is linked to on this panel
     * @var array<string, string> $taken panel_identifier => site server name
     * @var bool $guess the match rests on the port alone
     */
    $picked = $match ?? null;
    foreach ($rows as $row) {
        $picked = $current !== null && (string) $row['identifier'] === $current ? (string) $row['external_id'] : $picked;
    }
@endphp
<div class="flute-import-list flute-import-list--rich">
    @foreach($rows as $row)
        @php
            $owner = $taken[(string) $row['identifier']] ?? null;
            $ext = (string) $row['external_id'];
            $note = match (true) {
                $owner !== null => __('admin-server.panels.link.row_taken', ['%name%' => $owner]),
                $current !== null && (string) $row['identifier'] === $current => __('admin-server.panels.link.row_current'),
                $ext === (string) $match => $guess
                    ? (static fn(string $t): string => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1))(__('admin-server.import.review.why_port', ['%port%' => $row['port'], '%ip%' => $row['ip']]))
                    : __('admin-server.panels.link.row_match'),
                default => null,
            };
        @endphp
        @include('admin-server::import.row', [
            'server' => $row,
            'input' => 'radio',
            'name' => 'pick',
            'checked' => $ext === $picked,
            'disabled' => $owner !== null,
            'note' => $note,
        ])
    @endforeach
</div>
