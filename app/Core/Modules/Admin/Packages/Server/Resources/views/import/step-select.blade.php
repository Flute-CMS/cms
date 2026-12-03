@php
    /**
     * Port-only look-alikes start unticked; servers already linked are only listed.
     *
     * @var list<array<string, mixed>> $servers
     * @var array<string, \Flute\Core\Database\Entities\Server> $matches external_id => site server
     * @var ?int $connectionId null = one-off import (nothing to link to)
     */
    $link = $guess = $new = $done = [];
    foreach ($servers as $row) {
        $site = $matches[(string) $row['external_id']] ?? null;
        if ($site === null) {
            $new[] = $row;
        } elseif ($connectionId !== null && (int) $site->panel_connection_id === $connectionId && (string) $site->panel_identifier === (string) $row['identifier']) {
            $done[] = [$row, $site];
        } elseif (\Flute\Admin\Packages\Server\Support\PanelMatch::isGuess($row, $site, $connectionId)) {
            $guess[] = [$row, $site];
        } else {
            $link[] = [$row, $site];
        }
    }
    // Names of the panels the listed servers sit in now, read only when there is a list to sign.
    $panels = [];
    foreach ($link === [] ? [] : \Flute\Core\Database\Entities\PanelConnection::findAll() as $p) {
        $panels[$p->id] = $p->name;
    }
@endphp
<div class="flute-import-review">
    <p class="flute-import-review__lead">
        {{ __('admin-server.import.review.summary', ['%count%' => count($servers), '%link%' => count($link) + count($guess) + count($done), '%new%' => count($new)]) }}
    </p>

    @if($link !== [])
        <div class="flute-import-list flute-import-list--rich">
            <div class="flute-import-list__head">
                <span>{{ __($connectionId !== null ? 'admin-server.import.review.link' : 'admin-server.import.review.exists', ['%count%' => count($link)]) }}</span>
                @if($connectionId !== null && count($link) > 1)
                    <button type="button" class="flute-import-list__toggle" data-import-toggle-all>{{ __('def.select_all') }}</button>
                @endif
            </div>
            @foreach($link as [$row, $site])
                @php
                    $elsewhere = (int) ($site->panel_connection_id ?? 0) > 0 && (int) $site->panel_connection_id !== (int) $connectionId;
                    $note = __('admin-server.import.review.is', ['%name%' => $site->name])
                        . ($elsewhere ? ' · ' . __('admin-server.import.review.now_in', ['%panel%' => $panels[$site->panel_connection_id] ?? '—']) : '');
                @endphp
                @include('admin-server::import.row', [
                    'server' => $row,
                    'input' => $connectionId !== null ? 'checkbox' : null,
                    'name' => 'selected[]',
                    'checked' => !$elsewhere,
                    'note' => $note,
                ])
            @endforeach
        </div>
    @endif

    @if($guess !== [])
        <div class="flute-import-list flute-import-list--rich">
            <div class="flute-import-list__head">
                <span>{{ __('admin-server.import.review.guess', ['%count%' => count($guess)]) }}</span>
            </div>
            @foreach($guess as [$row, $site])
                @include('admin-server::import.row', [
                    'server' => $row,
                    'input' => $connectionId !== null ? 'checkbox' : null,
                    'name' => 'selected[]',
                    'checked' => false,
                    'note' => __('admin-server.import.review.is', ['%name%' => $site->name]) . ' · '
                        . __('admin-server.import.review.why_port', ['%port%' => $row['port'], '%ip%' => $row['ip']]),
                ])
            @endforeach
        </div>
    @endif

    @if($new !== [])
        <div class="flute-import-list flute-import-list--rich">
            <div class="flute-import-list__head">
                <span>{{ __('admin-server.import.review.new', ['%count%' => count($new)]) }}</span>
                @if(count($new) > 1)
                    <button type="button" class="flute-import-list__toggle" data-import-toggle-all>{{ __('def.select_all') }}</button>
                @endif
            </div>
            @foreach($new as $row)
                @include('admin-server::import.row', ['server' => $row, 'input' => 'checkbox', 'name' => 'selected[]', 'checked' => !$row['suspended'], 'note' => null])
            @endforeach
        </div>
    @endif

    @if($done !== [])
        <p class="flute-import-review__done">
            {{ __('admin-server.import.review.done', ['%names%' => implode(', ', array_map(static fn($pair) => $pair[1]->name, $done))]) }}
        </p>
    @endif
</div>
