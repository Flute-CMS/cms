@php /** @var list<array{name: string, ok: bool, text: string}> $rows */ @endphp
<div data-flute-component="broadcast-test-result" role="status">
    @foreach($rows as $row)
        <p class="broadcast-note">
            <span class="flute-dot flute-dot--{{ $row['ok'] ? 'success' : 'warning' }}" aria-hidden="true"></span>
            <b>{{ $row['name'] }}</b>
            <span>{{ $row['text'] }}</span>
        </p>
    @endforeach
</div>
